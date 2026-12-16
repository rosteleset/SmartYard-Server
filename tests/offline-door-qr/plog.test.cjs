const assert = require("node:assert/strict");
const fs = require("node:fs");
const vm = require("node:vm");
const path = __dirname + "/../../client/modules/addresses/";
const ru = require(path + "i18n/ru.json");
const source = fs.readFileSync(path + "flatPlog.js", "utf8");
const plog = vm.runInNewContext(source.replace(/\.init\(\);\s*$/, ""), {
    i18n: key => ru[key.split(".")[1]],
});
const phone = "70000000000";
const ordinary = {event: "4", detailX: {phone}};
const qr = {event: "4", detailX: {phone, openMethod: "qr"}};
assert.equal(plog.formatDetail(ordinary), phone);
assert.equal(plog.formatDetail(qr), phone + " (QR-код)");
assert.equal(plog.filterEventsByType([ordinary, qr], [4]).length, 2);
