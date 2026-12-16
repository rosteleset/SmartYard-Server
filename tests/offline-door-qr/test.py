"""Run with python3 tests/offline-door-qr/test.py as an unprivileged user."""
import base64
from concurrent.futures import ThreadPoolExecutor
import hashlib
import hmac
import http.client
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import threading
import time
import unittest
from urllib.parse import urlsplit

SERVER = Path(__file__).resolve().parents[2] / "server"
PHONE = "70000000000"
VECTOR = json.loads(Path(__file__).with_name("vector.json").read_text())
CALLBACK = "/internal/frs/callback_qr"
CAMSHOT = SERVER / "hw/ip/camera/fake/img/callcenter.jpg"
LIVE_SHOT = SERVER / "hw/ip/domophone/ufanet/assets/display_image_default_1.jpg"


def qr(age=0, nonce=0, device=43, token=VECTOR["accessToken"]):
    message = f"rbt-qr-v1.{device}.{VECTOR['issuedAt'] - age}.{nonce:032x}"
    prk = hmac.digest(b"", token.encode(), "sha256")
    key = hmac.digest(prk, b"rbt/door-qr/v1\x01", "sha256")
    mac = hmac.digest(key, message.encode(), "sha256")
    return message + "." + base64.urlsafe_b64encode(mac).decode().rstrip("=")


def barcode(text):
    return {"format": "QR Code", "text": text, "position": [78, 78, 562, 78, 562, 562, 78, 562]}


class ExternalAPI(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def do_GET(self):
        self.server.snapshots.append(self.path)
        if self.path not in ("/barcode.jpg", "/face.jpg", "/bad.jpg", "/empty.jpg", "/dvr/101.jpg",
                             "/dvr/102.jpg", "/live/101.jpg", "/live/102.jpg"):
            self.send_error(404)
            return
        self.send_response(200)
        self.send_header("Content-Type", "image/jpeg")
        self.end_headers()
        if self.path.startswith("/live/"):
            self.wfile.write(LIVE_SHOT.read_bytes())
        elif self.path != "/empty.jpg":
            self.wfile.write(b"Invalid image" if self.path == "/bad.jpg" else CAMSHOT.read_bytes())

    def do_POST(self):
        body = self.rfile.read(int(self.headers.get("Content-Length", 0)))
        if self.path.startswith(("/frs/", "/lprs/", "/legacy/")):
            api, method = self.path.strip("/").split("/")
            if method in ("getBarcodeEvent", "bestQuality"):
                params = json.loads(body)
                self.server.lookups.append((api, method, params))
                base = f"http://127.0.0.1:{self.server.server_port}"
                if method == "getBarcodeEvent" and params == {"eventId": 4294967297}:
                    data = {"screenshot": f"{base}/{self.server.barcode_image}", "barcodes": [barcode(VECTOR["qr"])]}
                elif method == "bestQuality" and params.get("eventId") == 32:
                    data = {"screenshot": f"{base}/face.jpg", "left": 2, "top": 3, "width": 4, "height": 5}
                else:
                    self.send_response(204)
                    self.end_headers()
                    return
                self.send_response(200)
                self.end_headers()
                self.wfile.write(json.dumps({"code": 200, "data": data}).encode())
                return
            streams = self.server.streams[api]
            if method == "listStreams":
                data = list(streams.values())
            elif method == "listAllFaces":
                data = [7]
            else:
                params = json.loads(body)
                self.server.writes.append((api, method, params))
                if method == "addStream":
                    stream = str(params["streamId"])
                    streams[stream] = dict(params, streamId=stream)
                self.send_response(204)
                self.end_headers()
                return
            self.send_response(200)
            self.end_headers()
            self.wfile.write(json.dumps({"code": 200, "data": data}).encode())
            return
        self.send_response(200)
        self.end_headers()
        if "async_insert" in self.path:
            self.server.rows.append(json.loads(body))
        else:
            rows = [dict(row, phones=json.dumps(row["phones"]), domophone=json.dumps(row["domophone"]),
                         face=json.dumps(row.get("face", {})), preview=0) for row in self.server.rows]
            self.wfile.write(json.dumps({"data": rows}).encode())


class DoorQR(unittest.TestCase):
    @classmethod
    def sql(cls, statement):
        return subprocess.check_output([
            "psql", "-XqAt", "-h", cls.tmp, "-U", "postgres", "-d", "postgres", "-v", "ON_ERROR_STOP=1",
        ], input="SET client_min_messages=warning;\n" + statement, text=True).strip()

    @classmethod
    def redis(cls, *args):
        return subprocess.check_output(["redis-cli", "-s", cls.tmp / "redis.sock", *args], text=True).strip()

    @classmethod
    def start(cls, *args):
        proc = subprocess.Popen(args, cwd=cls.tmp, stdout=cls.log, stderr=cls.log)
        cls.addClassCleanup(proc.wait)
        cls.addClassCleanup(proc.terminate)
        return proc

    @classmethod
    def setUpClass(cls):
        temp = tempfile.TemporaryDirectory()
        cls.addClassCleanup(temp.cleanup)
        cls.tmp = Path(temp.name)
        cls.log = (cls.tmp / "test.log").open("w+")
        cls.addClassCleanup(cls.log.close)
        pg = Path(subprocess.check_output(["pg_config", "--bindir"], text=True).strip())
        subprocess.run([pg / "initdb", "-D", cls.tmp / "pg", "-U", "postgres", "-A", "trust",
                        "--no-locale", "-E", "UTF8"], check=True, stdout=cls.log)
        ctl = [pg / "pg_ctl", "-D", cls.tmp / "pg"]
        subprocess.run([*ctl, "-o", f"-F -k {cls.tmp} -h ''", "start"], check=True, stdout=cls.log)
        cls.addClassCleanup(subprocess.run, [*ctl, "-m", "immediate", "stop"], stdout=cls.log)
        schema = SERVER / "data/pgsql"
        cls.sql("CREATE ROLE rbt;\n" + (schema / "current_schema.sql").read_text().replace("SET transaction_timeout = 0;", ""))
        for migration in ["v89_devices_tree", "v90_sip_alt", "v94_subscriber_groups", "v97_lprs",
                          "v98_house_companies", "v100_lprs_valid_from", "v106_domophones_ble_config"]:
            cls.sql((schema / (migration + ".sql")).read_text())

        cls.start("redis-server", "--port", "0", "--unixsocket", "redis.sock", "--save", "")
        for name in ["backends", "extensions", "vendor", "i18n", "mobile", "internal", "api", "hw"]:
            (cls.tmp / name).symlink_to(SERVER / name)
        shutil.copytree(SERVER / "utils", cls.tmp / "utils")
        for entry in ["mobile.php", "internal.php"]:
            shutil.copy(SERVER / entry, cls.tmp)
        (cls.tmp / "config").mkdir()
        cls.api = HTTPServer(("127.0.0.1", 0), ExternalAPI)
        threading.Thread(target=cls.api.serve_forever, daemon=True).start()
        cls.addClassCleanup(cls.api.server_close)
        cls.addClassCleanup(cls.api.shutdown)
        cls.config = {
            "mobile": {"events_tracking": True},
            "clickhouse": {"port": cls.api.server_port},
            "db": {"dsn": f"pgsql:host={cls.tmp};dbname=postgres", "username": "postgres"},
            "redis": {"host": str(cls.tmp / "redis.sock"), "port": 0},
            "api": {"mobile": "/mobile", "internal": "/internal"},
            "backends": {
                "plog": {"backend": "clickhouse", "time_shift": 0, "max_call_length": 60,
                         "ttl_temp_record": 900, "ttl_camshot_days": 1, "back_time_shift_video_shot": 0,
                         "cron_process_events_scheduler": "1min"},
                "isdn": {"backend": "lanta", "common_secret": ""},
                "households": {"backend": "internal", "test_numbers": [PHONE]},
                "addresses": {"backend": "internal"}, "cameras": {"backend": "internal"},
            },
        }
        cls.port = cls.serve()
        cls.peer = cls.serve()

    @classmethod
    def serve(cls):
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0))
            port = sock.getsockname()[1]
        proc = cls.start("php", "-d", "xdebug.mode=off", "-S", f"127.0.0.1:{port}",
                         Path(__file__).with_name("router.php").resolve())
        for _ in range(100):
            if proc.poll() is not None:
                break
            with socket.socket() as probe:
                if (cls.tmp / "redis.sock").exists() and probe.connect_ex(("127.0.0.1", port)) == 0:
                    return port
            time.sleep(0.02)
        raise RuntimeError((cls.tmp / "test.log").read_text())

    def setUp(self):
        (self.tmp / "config/config.json").write_text(json.dumps(self.config))
        self.api.rows = []
        self.redis("FLUSHDB")
        self.sql(f"""
            TRUNCATE houses_subscribers_devices, houses_subscribers_mobile, houses_flats_subscribers,
                     addresses_houses, houses_flats, plog_door_open, houses_domophones, houses_entrances,
                     houses_entrances_flats, houses_houses_entrances, houses_flats_devices, houses_watchers,
                     cameras, frs_links_faces, frs_faces RESTART IDENTITY CASCADE;
            INSERT INTO houses_subscribers_mobile (id, subscriber_name) VALUES ('{PHONE}', 'Test');
            INSERT INTO addresses_houses (house_full, house) VALUES ('Test house', '1');
            INSERT INTO houses_flats (address_house_id, flat, plog) VALUES (1, '1', 1);
        """)

    def post(self, url, data, status=200, token=None, elapsed=0, port=None):
        conn = http.client.HTTPConnection("127.0.0.1", port or self.port, timeout=5)
        headers = {"Content-Type": "application/json", "Test-Elapsed": str(elapsed)}
        if token:
            headers["Authorization"] = "Bearer " + token
        conn.request("POST", url, json.dumps(data), headers)
        res = conn.getresponse()
        body = res.read()
        conn.close()
        self.assertEqual(res.status, status, (body, (self.tmp / "test.log").read_text()[-1500:]))
        return res.headers, json.loads(body)["data"] if status == 200 else body

    def cli(self, code):
        return subprocess.check_output(["php", "-d", "xdebug.mode=off", "-r", """
            require 'utils/functions.php';
            require 'utils/error.php';
            require 'utils/loader.php';
            require 'utils/PDOExt.php';
            require 'utils/debug.php';
            require 'backends/backend.php';
            $config = loadConfiguration();
            $redis = new Redis();
            $redis->connect($config['redis']['host']);
            $db = new PDOExt($config['db']['dsn'], 'postgres');
        """ + code], cwd=self.tmp, text=True)

    def link_entrance(self):
        self.sql("""
            INSERT INTO houses_flats_subscribers VALUES (1, 1, 0);
            INSERT INTO houses_domophones (enabled, model, server, url, credentials, dtmf, ip)
              VALUES (1, 'dummy.json', '', 'http://127.0.0.1', '', '', '127.0.0.1');
            INSERT INTO houses_entrances (entrance, house_domophone_id, domophone_output, camera_id, alt_camera_id_7)
              VALUES ('A', 1, 0, 101, 102);
            INSERT INTO houses_entrances_flats VALUES (1, 1);
        """)

    def prepare_qr(self, token=VECTOR["accessToken"]):
        self.link_entrance()
        self.sql(f"""INSERT INTO houses_subscribers_devices (subscriber_device_id, house_subscriber_id, auth_token)
                     VALUES (43, 1, '{token}')""")

    def frame(self, codes, camera="101", event_id=23, **kwargs):
        self.post(CALLBACK, {"streamId": camera, "eventId": event_id, "date": "2026-12-16T09:00:05+00:00",
                             "barcodes": codes}, 204, **kwargs)

    def commands(self):
        return self.redis("LRANGE", "commands", "0", "-1").splitlines()

    def events(self):
        return self.sql("SELECT event, door, detail FROM plog_door_open ORDER BY plog_door_open_id").splitlines()

    def test_vector(self):
        self.prepare_qr()
        text = VECTOR["qr"]
        for invalid in [text + "=", text + "\n", text.replace("v1", "v2"), text.replace(".43.", ".44."),
                        text.replace("1797411600", "1797411599"), text.replace("0001", "0101"),
                        text.replace("OiC", "aiC"), text.replace("0e0f", "0E0F")]:
            self.frame([barcode(invalid)])
        self.assertEqual(self.commands(), [])
        self.frame([barcode(text)])
        self.frame([barcode(text)], "102")
        self.assertEqual(self.commands(), ["http://127.0.0.1/0"])
        self.assertEqual(self.events(), [f"4|0|{PHONE}|qr|101|23"])
        log = (self.tmp / "test.log").read_text()
        for value in ["qr", "nonce", "accessToken", "keyHex", "mac"]:
            self.assertFalse(VECTOR[value] in log, f"Logged {value}")

    def test_lifetime(self):
        self.prepare_qr()
        for age in [-61, 600, 601]:
            self.frame([barcode(qr(age))])
        self.frame([barcode(qr(599))], elapsed=1)
        self.assertEqual(self.commands(), [])
        for nonce, age in enumerate([-60, 0, 599]):
            code = barcode(qr(age, nonce))
            key = f"door-qr:43:{nonce:032x}"
            self.frame([code])
            remaining = int(self.redis("PTTL", key))
            self.assertTrue((600 - age) * 1000 - 750 < remaining <= (600 - age) * 1000)
            self.frame([code])
            self.assertLess(int(self.redis("PTTL", key)), remaining)
        self.assertEqual(len(self.commands()), 3)
        config = json.loads((self.tmp / "config/config.json").read_text())
        config["backends"]["frs"] = {"door_qr_ttl": 90, "door_qr_clock_skew": 0}
        (self.tmp / "config/config.json").write_text(json.dumps(config))
        for age in [-1, 90]:
            self.frame([barcode(qr(age, 3))])
        self.assertEqual(len(self.commands()), 3)
        self.frame([barcode(qr(89, 3))])
        self.assertEqual(len(self.commands()), 4)

    def test_malformed_frame(self):
        self.prepare_qr()
        item = barcode(qr())
        for stream in [None, False, 101.0, -101, 0, "0", "0101", "101.0", "101 ", "101\n", "1e2", "2147483648", [], {}]:
            self.frame([item], stream)
        for codes in [None, "qr", item, {"0": item}, [], [dict(item, format="Code 128")]]:
            self.frame(codes)
        self.assertEqual(self.commands(), [])
        self.assertEqual(self.events(), [])

    def test_access_revocation(self):
        self.prepare_qr()
        code = [barcode(qr())]
        self.frame(code, "103")
        self.sql("INSERT INTO houses_flats_devices VALUES (1, 43, 1); DELETE FROM houses_flats_subscribers")
        self.frame(code)
        self.sql("INSERT INTO houses_flats_subscribers VALUES (1, 1, 1)")
        for block in ["auto_block", "admin_block", "manual_block"]:
            self.sql(f"UPDATE houses_flats SET {block} = 1")
            self.frame(code)
            self.sql(f"UPDATE houses_flats SET {block} = 0")
        self.sql("UPDATE houses_subscribers_devices SET auth_token = 'rotated'")
        self.frame(code)
        self.sql("DELETE FROM houses_subscribers_devices")
        self.frame(code)
        self.assertEqual(self.commands(), [])
        self.assertEqual(self.events(), [])
        self.sql(f"""INSERT INTO houses_subscribers_devices (subscriber_device_id, house_subscriber_id, auth_token)
                     VALUES (43, 1, '{VECTOR['accessToken']}'), (44, 1, 'other')""")
        self.frame(code, "102")
        self.frame([barcode(qr(device=44, token="other"))])
        self.assertEqual(len(self.commands()), 2)

    def test_outputs(self):
        self.prepare_qr()
        self.sql(f"""
            INSERT INTO houses_flats (address_house_id, flat, auto_block) VALUES (1, '2', 1);
            INSERT INTO houses_flats_subscribers VALUES (2, 1, 0);
            INSERT INTO houses_houses_entrances VALUES (1, 1, 1), (2, 1, 2);
            INSERT INTO houses_entrances (entrance, house_domophone_id, domophone_output, camera_id)
              VALUES ('B', 1, 1, 101), ('C', 1, 2, 101), ('D', 1, 3, 101);
            INSERT INTO houses_entrances_flats VALUES (2, 2), (2, 1), (3, 1), (4, 2);
            INSERT INTO houses_watchers (subscriber_device_id, house_flat_id, event_type, event_detail)
              VALUES (43, 1, '4', '{PHONE}');
            UPDATE houses_subscribers_devices SET push_token = 'push', platform = 0, ua = 'en,test';
        """)
        self.redis("SADD", "fail", "0", "1", "2")
        self.frame([barcode(qr())])
        self.assertEqual(self.events(), [])
        self.redis("DEL", "fail")
        self.frame([barcode(qr())])
        self.assertEqual(self.events(), [])
        self.redis("SADD", "fail", "0")
        self.frame([barcode(qr(nonce=1))])
        self.assertEqual(self.commands(), [f"http://127.0.0.1/{n}" for n in [0, 1, 2]] * 2)
        self.assertEqual(self.events(), [f"4|1|{PHONE}|qr|101|23"])
        self.assertEqual(self.redis("LRANGE", "pushes", "0", "-1"), f'Test house,  opened from app by user "{PHONE}"')

    def test_concurrent_replay(self):
        self.prepare_qr()
        with ThreadPoolExecutor(max_workers=2) as pool:
            for n in range(5):
                code = [barcode(qr(nonce=n))]
                one = pool.submit(self.frame, code, "101")
                two = pool.submit(self.frame, code, "102", port=self.peer)
                one.result()
                two.result()
        self.assertEqual(len(self.commands()), 5)
        self.assertEqual(len(self.events()), 5)

    def test_redis_failure(self):
        self.prepare_qr()
        self.redis("ACL", "SETUSER", "default", "-set")
        try:
            self.frame([barcode(qr())])
        finally:
            self.redis("ACL", "SETUSER", "default", "+set")
        config = dict(self.config, redis={"host": str(self.tmp / "offline.sock"), "port": 0})
        (self.tmp / "config/config.json").write_text(json.dumps(config))
        self.post(CALLBACK, {"streamId": "101", "barcodes": [barcode(qr())]}, 555)
        self.assertEqual(self.commands(), [])
        self.assertEqual(self.events(), [])

    def test_multiple_codes(self):
        self.prepare_qr()
        first, second, third = [barcode(qr(nonce=n)) for n in range(3)]
        self.sql("""INSERT INTO houses_subscribers_mobile (id) VALUES ('70000000001');
                    INSERT INTO houses_subscribers_devices (subscriber_device_id, house_subscriber_id, auth_token)
                    VALUES (44, 2, 'other')""")
        denied = barcode(qr(device=44, token="other"))
        self.frame([None, 42, {}, {"format": "QR Code", "text": []}, dict(first, format="Data Matrix"),
                    barcode("invalid"), barcode(qr(600)), denied, first, second])
        self.assertEqual(len(self.events()), 1)
        self.frame([first, second, third])
        self.assertEqual(len(self.events()), 2)
        self.frame([third])
        self.assertEqual(len(self.events()), 3)
        self.sql("INSERT INTO houses_flats_subscribers VALUES (1, 2, 1)")
        self.frame([denied])
        self.assertEqual(self.events()[-1], "4|0|70000000001|qr|101|23")

    def test_failure_then_success(self):
        self.prepare_qr()
        first, second, third = [barcode(qr(nonce=n)) for n in range(3)]
        self.redis("SADD", "fail-once", "0")
        self.redis("CONFIG", "RESETSTAT")
        self.frame([first, first, second, third])
        self.assertEqual(len(self.commands()), 2)
        self.assertEqual(len(self.events()), 1)
        self.assertIn("cmdstat_set:calls=2,", self.redis("INFO", "commandstats"))
        self.frame([first, second])
        self.assertEqual(len(self.commands()), 2)
        self.frame([third])
        self.assertEqual(len(self.commands()), 3)

    def test_frs_streams(self):
        self.prepare_qr()
        base = f"http://127.0.0.1:{self.api.server_port}"
        internal = f"http://127.0.0.1:{self.port}/internal"
        self.api.streams = {"frs": {}, "lprs": {}, "legacy": {}}
        self.api.writes = []
        config = json.loads((self.tmp / "config/config.json").read_text())
        config["api"]["internal"] = internal
        defaults = {"flag-process-barcodes": False}
        config["backends"]["frs"] = {"backend": "internal", "cron_sync_data_scheduler": "5min", "servers": [
            {"api": "frs", "url": base + "/frs", "defaultConfig": defaults},
            {"api": "lprs", "url": base + "/lprs"},
            {"url": base + "/legacy"},
        ]}
        (self.tmp / "config/config.json").write_text(json.dumps(config))
        self.sql(f"""
            INSERT INTO cameras (camera_id, enabled, model, url, credentials, frs, ext) VALUES
              (101, 1, 'beward.json', '', '', '{base}/frs', '{{"flag-process-barcodes":true}}'),
              (102, 1, 'beward.json', '', '', '{base}/frs', '{{"flag-process-barcodes":false}}'),
              (103, 1, 'beward.json', '', '', '{base}/frs', NULL),
              (104, 1, 'beward.json', '', '', '{base}/lprs', NULL),
              (105, 1, 'beward.json', '', '', '{base}/legacy', '{{"flag-process-barcodes":true}}');
            INSERT INTO frs_faces VALUES (7, 'face', 'event');
            INSERT INTO frs_links_faces VALUES (1, 1, 7);
        """)
        self.cli("""
            foreach ([101, 102, 103, 105] as $id) {
                $camera = loadBackend('cameras')->getCamera($id);
                loadBackend('frs')->addStreamFrs($camera, $id === 101 ? [7] : []);
            }
        """)
        streams = self.api.streams["frs"]
        expected = internal + "/frs/callback_qr"
        for stream in ["101", "102", "103"]:
            self.assertEqual(streams[stream]["callbackBarcodes"], expected)
            self.assertEqual(streams[stream]["callback"], internal + "/frs/callback?stream_id=" + stream)
        self.assertEqual(streams["101"]["config"], {"flag-process-barcodes": True})
        self.assertEqual(streams["102"]["config"], {"flag-process-barcodes": False})
        self.assertNotIn("config", streams["103"])
        legacy = self.api.streams["legacy"]
        legacy_urls = {"url": internal + "/frs/camshot/105", "callback": internal + "/frs/callback?stream_id=105"}
        self.assertEqual(legacy.pop("105"), {"streamId": "105", **legacy_urls})
        del streams["101"]["callbackBarcodes"]
        streams["102"]["callbackBarcodes"] = "old"
        del streams["103"]
        self.api.writes.clear()
        sync = 'echo (int)loadBackend("frs")->cron("5min");'
        self.assertEqual(self.cli(sync), "1")
        self.assertEqual(len([w for w in self.api.writes if w[1] == "addStream"]), 5)
        self.assertEqual(legacy["105"], {"streamId": "105", "faces": [], **legacy_urls})
        legacy["105"] = {"streamId": "105", "faces": []}
        self.assertEqual(streams["101"]["faces"], [7])
        for stream, flag in [("101", True), ("102", False), ("103", None)]:
            self.assertEqual(streams[stream]["callbackBarcodes"], expected)
            self.assertIs(streams[stream].get("config", {}).get("flag-process-barcodes"), flag)
        plates = self.api.streams["lprs"]["104"]
        self.assertNotIn("callbackBarcodes", plates)
        self.assertEqual(plates["config"]["callback-url"], internal + "/lprs/callback?stream_id=104")
        self.api.writes.clear()
        self.assertEqual(self.cli(sync), "1")
        self.assertEqual(self.api.writes, [("frs", "setStreamDefaultConfig", defaults)])
        callback = urlsplit(streams["101"]["callbackBarcodes"])
        self.post(callback.path, {"streamId": "101", "barcodes": [barcode(VECTOR["qr"])]}, 204, port=callback.port)
        self.assertEqual(self.events(), [f"4|0|{PHONE}|qr|101|"])

    def prepare_camshots(self):
        self.prepare_qr()
        self.api.lookups = []
        self.api.snapshots = []
        self.api.barcode_image = "barcode.jpg"
        base = f"http://127.0.0.1:{self.api.server_port}"
        config = json.loads((self.tmp / "config/config.json").read_text())
        config["backends"]["frs"] = {"backend": "internal", "open_door_timeout": 10, "servers": [
            {"api": "frs", "url": base + "/frs"}, {"url": base + "/legacy"},
        ]}
        (self.tmp / "config/config.json").write_text(json.dumps(config))
        self.sql(f"""
            INSERT INTO cameras (camera_id, enabled, model, url, credentials, frs, dvr_stream) VALUES
              (101, 1, 'beward.json', '', '', '{base}/frs', '{base}/dvr/101.jpg'),
              (102, 1, 'beward.json', '', '', '{base}/frs', '{base}/dvr/102.jpg');
        """)

    def prepare_pushes(self, memfs=False):
        self.prepare_camshots()
        if memfs:
            path = self.tmp / "config/config.json"
            config = json.loads(path.read_text())
            config["backends"]["memfs"] = {"backend": "internal", "path": str(self.tmp / "memfs")}
            path.write_text(json.dumps(config))
        self.sql(f"""
            UPDATE cameras SET ext = json_build_object('snapshotUrl',
                'http://127.0.0.1:{self.api.server_port}/live/' || camera_id || '.jpg');
            INSERT INTO houses_subscribers_devices (subscriber_device_id, house_subscriber_id, auth_token)
                VALUES (44, 1, 'other');
            UPDATE houses_subscribers_devices SET push_token = 'push' || subscriber_device_id, platform = 0, ua = 'en,test';
            INSERT INTO frs_faces VALUES (7, 'face', 'event');
            INSERT INTO frs_links_faces VALUES (1, 1, 7);
            INSERT INTO subscriber_groups VALUES (9, 1, 1, 'Family');
            INSERT INTO link_face_subscriber_group VALUES (9, 7);
            INSERT INTO houses_watchers (subscriber_device_id, house_flat_id, event_type, event_detail)
                VALUES (43, 1, '4', '{PHONE}'), (44, 1, '4', '{PHONE}'), (43, 1, '5', '9'), (44, 1, '5', '9');
        """)

    def check_pushes(self, expected, message):
        self.assertEqual(self.redis("LRANGE", "pushes", "0", "-1").splitlines(), [message] * 2)
        hashes = self.redis("LRANGE", "push_hashes", "0", "-1").splitlines()
        self.assertEqual(len(set(hashes)), 2)
        for key in hashes:
            self.assertEqual(self.redis("GET", "live_" + key), "101")
            conn = http.client.HTTPConnection("127.0.0.1", self.port, timeout=5)
            conn.request("GET", "/mobile/call/camshot/" + key)
            res = conn.getresponse()
            self.assertEqual(res.status, 200)
            self.assertEqual(hashlib.sha256(res.read()).digest(), hashlib.sha256(expected.read_bytes()).digest())
            conn.close()

    def test_qr_push_frame(self):
        self.prepare_pushes()
        self.frame([barcode(VECTOR["qr"])], camera="102", event_id=4294967297)
        self.assertEqual(self.api.lookups, [("frs", "getBarcodeEvent", {"eventId": 4294967297})])
        self.assertEqual(self.api.snapshots, ["/barcode.jpg"])
        self.check_pushes(CAMSHOT, f'Test house,  opened from app by user "{PHONE}"')

    def test_face_push_frame_memfs(self):
        self.prepare_pushes(memfs=True)
        self.post("/internal/frs/callback?stream_id=102", {"faceId": 7, "eventId": 32}, 204)
        self.assertEqual(self.api.lookups, [("frs", "bestQuality", {"streamId": 102, "eventId": 32})])
        self.assertEqual(self.api.snapshots, ["/face.jpg"])
        self.check_pushes(CAMSHOT, 'Test house,  opened by face "Family"')
        self.assertEqual(self.process_camshots(), [hashlib.sha256(CAMSHOT.read_bytes()).hexdigest()])
        row, = self.api.rows
        self.assertEqual(row["face"], {"left": 2, "top": 3, "width": 4, "height": 5, "faceId": "7"})

    def test_qr_push_without_event_id(self):
        self.prepare_pushes()
        self.post(CALLBACK, {"streamId": "102", "barcodes": [barcode(VECTOR["qr"])]}, 204)
        self.assertEqual(self.api.lookups, [])
        self.assertEqual(self.api.snapshots, ["/live/102.jpg"])
        self.check_pushes(LIVE_SHOT, f'Test house,  opened from app by user "{PHONE}"')

    def test_push_frame_fallback(self):
        self.prepare_pushes()
        self.api.barcode_image = "bad.jpg"
        self.frame([barcode(VECTOR["qr"])], camera="102", event_id=4294967297)
        self.assertEqual(self.api.snapshots, ["/bad.jpg", "/live/102.jpg"])
        self.check_pushes(LIVE_SHOT, f'Test house,  opened from app by user "{PHONE}"')
        self.redis("DEL", "pushes", "push_hashes")
        self.api.snapshots.clear()
        self.post("/internal/frs/callback?stream_id=102", {"faceId": 7, "eventId": 33}, 204)
        self.assertEqual(self.api.snapshots, ["/live/102.jpg"])
        self.check_pushes(LIVE_SHOT, 'Test house,  opened by face "Family"')

    def test_regular_app_push(self):
        self.prepare_pushes()
        self.post("/mobile/address/openDoor", {"domophoneId": 1}, 204, token=VECTOR["accessToken"])
        self.assertEqual(self.api.lookups, [])
        self.assertEqual(self.api.snapshots, ["/live/101.jpg"])
        self.check_pushes(LIVE_SHOT, f'Test house,  opened from app by user "{PHONE}"')

    def test_panel_push(self):
        self.prepare_pushes()
        self.sql("UPDATE houses_watchers SET event_type = '3', event_detail = 'ABC' WHERE event_type = '4'")
        self.post("/internal/actions/openDoor", {"ip": "127.0.0.1", "subId": None, "date": 1797411600,
                                                 "door": 0, "event": 3, "detail": "ABC"}, 201)
        self.assertEqual(self.api.lookups, [])
        self.assertEqual(self.api.snapshots, ["/live/101.jpg"])
        self.check_pushes(LIVE_SHOT, 'Test house,  opened by rfId "ABC"')

    def process_camshots(self):
        self.sql("UPDATE plog_door_open SET date = plog_door_open_id")
        return self.cli("""
            $backends['files'] = new class {
                function contentsToStream($data) {
                    $stream = fopen('php://temp', 'w+');
                    fwrite($stream, $data);
                    rewind($stream);
                    return $stream;
                }
                function addFile($name, $stream, $metadata) {
                    echo hash('sha256', stream_get_contents($stream)), PHP_EOL;
                    return '10001000-0000-0000-0000-000000000001';
                }
                function toGUIDv4($id) { return $id; }
            };
            $backends['dvr'] = new class {
                function getUrlOfScreenshot($cam, $date) { return $cam['dvrStream']; }
            };
            loadBackend('plog')->cron('1min');
        """).splitlines()

    def test_qr_camshot(self):
        self.prepare_camshots()
        self.frame([barcode(VECTOR["qr"])], camera="102", event_id=4294967297)
        self.assertEqual(self.api.lookups, [])
        self.assertEqual(self.process_camshots(), [hashlib.sha256(CAMSHOT.read_bytes()).hexdigest()])
        self.assertEqual(self.api.lookups, [("frs", "getBarcodeEvent", {"eventId": 4294967297})])
        self.assertEqual(self.api.snapshots, ["/barcode.jpg"])
        row, = self.api.rows
        self.assertEqual(row["domophone"]["camera_id"], 102)
        self.assertEqual(row["preview"], 2)
        self.assertIn("image_uuid", row)
        self.assertNotIn("face", row)
        self.assertEqual(row["phones"], {"user_phone": PHONE, "open_method": "qr"})
        self.assertNotIn(VECTOR["qr"], json.dumps(row))

    def test_qr_camshot_fallback(self):
        self.prepare_camshots()
        self.frame([barcode(qr())], camera="102")
        self.frame([barcode(qr(nonce=1))], camera="102", event_id=-1)
        self.sql(f"""
            INSERT INTO plog_door_open (date, ip, event, door, detail) VALUES
              (1, '127.0.0.1', 4, 0, '{PHONE}|qr'),
              (1, '127.0.0.1', 4, 0, '{PHONE}');
        """)
        self.process_camshots()
        self.assertEqual([method for _, method, _ in self.api.lookups], ["getBarcodeEvent", "bestQuality"])
        self.assertEqual(self.api.lookups[0][2], {"eventId": 23})
        self.assertEqual(int(self.api.lookups[1][2]["streamId"]), 101)
        self.assertEqual(self.api.snapshots, ["/dvr/102.jpg", "/dvr/102.jpg", "/dvr/101.jpg", "/dvr/101.jpg"])
        self.assertEqual([row["preview"] for row in self.api.rows], [1] * 4)
        self.assertEqual([row["phones"].get("open_method") for row in self.api.rows], ["qr", "qr", "qr", None])

    def test_bad_qr_image_and_legacy_frs(self):
        self.prepare_camshots()
        self.api.barcode_image = "bad.jpg"
        self.sql(f"UPDATE cameras SET frs = 'http://127.0.0.1:{self.api.server_port}/legacy' WHERE camera_id = 101")
        self.frame([barcode(qr())], camera="102", event_id=4294967297)
        self.frame([barcode(qr(nonce=1))], camera="101", event_id=24)
        self.process_camshots()
        self.assertEqual(self.api.lookups, [("frs", "getBarcodeEvent", {"eventId": 4294967297})])
        self.assertEqual(self.api.snapshots, ["/bad.jpg", "/dvr/102.jpg", "/dvr/101.jpg"])
        self.assertEqual([row["preview"] for row in self.api.rows], [1, 1])

    def test_missing_qr_camshot_and_empty_dvr(self):
        self.prepare_camshots()
        self.sql(f"UPDATE cameras SET dvr_stream = 'http://127.0.0.1:{self.api.server_port}/empty.jpg'")
        self.frame([barcode(qr())])
        self.assertEqual(self.process_camshots(), [])
        self.assertEqual(self.api.lookups, [("frs", "getBarcodeEvent", {"eventId": 23})])
        self.assertEqual(self.api.snapshots, ["/empty.jpg"])
        row, = self.api.rows
        self.assertEqual(row["preview"], 0)
        self.assertNotIn("image_uuid", row)

    def test_opening_log(self):
        self.prepare_qr("legacy")
        self.sql(f"""
            INSERT INTO plog_door_open (date, ip, event, door, detail) VALUES
              (extract(epoch from now())::int - 2, '127.0.0.1', 4, 0, '{PHONE}|qr'),
              (extract(epoch from now())::int - 1, '127.0.0.1', 4, 0, '{PHONE}');
        """)
        self.cli('loadBackend("plog")->cron("1min");')
        self.assertEqual([row["phones"] for row in self.api.rows], [
            {"user_phone": PHONE, "open_method": "qr"}, {"user_phone": PHONE}])
        self.assertEqual([row["flat_id"] for row in self.api.rows], [1, 1])
        self.api.rows.append(dict(self.api.rows[-1], phones={"user_phone": "70000000001"}))
        face = {"left": "1", "top": "2", "width": "3", "height": "4"}
        self.api.rows.append(dict(self.api.rows[0], face=face))
        params = {"flatId": 1, "day": "2026-12-16"}
        mobile = self.post("/mobile/address/plog", params, token="legacy")[1]
        admin = json.loads(self.cli(r"""
            require 'api/api.php';
            require 'api/plog/events.php';
            echo json_encode(\api\plog\events::GET(['flatId'=>1,'day'=>'2026-12-16'])[200]['events']);
        """))
        for events in [mobile, admin]:
            self.assertEqual([e["event"] for e in events], ["4"] * 4)
            self.assertEqual([e["detailX"] for e in events], [
                {"phone": PHONE, "openMethod": "qr"}, {"phone": PHONE}, {"phone": "70000000001"},
                {"phone": PHONE, "openMethod": "qr", "face": face}])

    def test_current_session(self):
        self.prepare_qr()
        token = VECTOR["accessToken"]
        headers, _ = self.post("/mobile/address/getAddressList", {}, token=token)
        self.assertEqual(headers["RBT-Device-Id"], "43")
        self.sql("DELETE FROM houses_flats_subscribers")
        headers, _ = self.post("/mobile/address/getAddressList", {}, 204, token)
        self.assertEqual(headers["RBT-Device-Id"], "43")

    def test_new_session(self):
        self.sql("TRUNCATE houses_subscribers_mobile RESTART IDENTITY CASCADE")
        data = {"userPhone": PHONE, "deviceToken": "phone", "platform": 0}
        first = self.post("/mobile/user/checkPhone", data)[1]
        self.assertEqual(first["names"], {"name": "", "patronymic": "", "last": ""})
        self.link_entrance()
        self.redis("SET", "USERPIN:" + PHONE, "1234")
        again = self.post("/mobile/user/confirmCode", dict(data, smsCode="1234"))[1]
        self.assertEqual(first["deviceId"], again["deviceId"])
        self.frame([barcode(qr(device=first["deviceId"], token=first["accessToken"]))])
        self.assertFalse(self.commands())
        self.frame([barcode(qr(device=again["deviceId"], token=again["accessToken"]))])
        self.assertEqual(self.events(), [f"4|0|{PHONE}|qr|101|23"])

    def test_refused_device_insert(self):
        self.sql("""
            CREATE FUNCTION refuse_device() RETURNS trigger LANGUAGE plpgsql AS
                $$ BEGIN RETURN NULL; END $$;
            CREATE TRIGGER refuse BEFORE INSERT ON houses_subscribers_devices
                FOR EACH ROW EXECUTE FUNCTION refuse_device();
        """)
        try:
            for method in ["checkPhone", "confirmCode"]:
                self.redis("SET", "USERPIN:" + PHONE, "1234")
                self.post("/mobile/user/" + method, {"userPhone": PHONE, "deviceToken": "new",
                                                     "smsCode": "1234", "platform": 0}, 403)
        finally:
            self.sql("DROP FUNCTION refuse_device() CASCADE")

    def test_device_id(self):
        for method in ["checkPhone", "confirmCode"]:
            def login(status=200):
                self.redis("SET", "USERPIN:" + PHONE, "1234")
                return self.post("/mobile/user/" + method, {
                    "userPhone": PHONE, "deviceToken": method, "smsCode": "1234", "platform": 0,
                }, status)[1]

            first = login()
            self.assertIs(type(first["deviceId"]), int)
            self.assertGreater(first["deviceId"], 0)
            self.assertEqual(first["names"]["name"], "Test")
            again = login()
            self.assertEqual(first["deviceId"], again["deviceId"])
            self.assertNotEqual(first["accessToken"], again["accessToken"])
            self.assertNotIn("RBT-Device-Id", self.post("/mobile/address/getAddressList", {}, 401, first["accessToken"])[0])
            self.sql("""CREATE RULE refuse AS ON UPDATE TO houses_subscribers_devices
                        WHERE NEW.auth_token <> OLD.auth_token DO INSTEAD NOTHING""")
            login(500)
            self.sql("DROP RULE refuse ON houses_subscribers_devices")
            if method == "checkPhone":
                other = again
        self.assertNotEqual(other["deviceId"], again["deviceId"])
        for session in [other, again]:
            token = session["accessToken"]
            headers, body = self.post("/mobile/address/getAddressList", {}, 204, token)
            self.assertEqual(headers["RBT-Device-Id"], str(session["deviceId"]))
            self.assertFalse(body)
            self.assertNotIn("RBT-Device-Id", self.post("/mobile/user/ping", {}, 204, token)[0])
        self.sql("INSERT INTO houses_flats_subscribers VALUES (1, 1, 0)")
        headers, houses = self.post("/mobile/address/getAddressList", {}, 200, token)
        self.assertEqual(headers["RBT-Device-Id"], str(again["deviceId"]))
        self.assertEqual(houses[0]["address"], "Test house")


if __name__ == "__main__":
    unittest.main()
