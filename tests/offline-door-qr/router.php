<?php

namespace internal\frs {
    function time(): int {
        static $calls = 0;
        return 1797411600 + ($calls++ ? (int)($_SERVER['HTTP_TEST_ELAPSED'] ?? 0) : 0);
    }
}

namespace hw\ip\domophone\dummy\custom {
    class dummy {
        public function __construct(private string $url) {}

        public function openLock(int $output): void {
            global $redis;
            $redis->rPush('commands', "$this->url/$output");
            if ($redis->sIsMember('fail', $output) || $redis->sRem('fail-once', $output)) {
                throw new \RuntimeException("Offline");
            }
        }
    }
}

namespace backends\isdn {
    function file_get_contents($url, ...$args) {
        global $redis;
        parse_str(parse_url($url, PHP_URL_QUERY), $params);
        if ($params['action'] === 'push') {
            $redis->rPush('pushes', $params['msg']);
            $redis->rPush('push_hashes', $params['hash']);
            return 'ok';
        }
        return 'false';
    }
}

namespace {
    // Disable outgoing verification calls. Both login methods use local test fixtures.
    stream_wrapper_unregister('https');
    require str_starts_with($_SERVER['REQUEST_URI'], '/mobile/') ? 'mobile.php' : 'internal.php';
}
