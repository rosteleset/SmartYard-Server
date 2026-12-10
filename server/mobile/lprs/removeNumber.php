<?php

/**
 * @api {post} /mobile/lprs/removeNumber remove license plate number
 * @apiVersion 1.0.0
 * @apiDescription **ready**
 *
 * @apiGroup LPRS
 *
 * @apiHeader {String} authorization authorization token
 *
 * @apiBody {integer} flatId flat identifier
 * @apiBody {String} number license plate number
 * @apiBody {String} [countryCode="ru"] two-letter country code in lowercase
 */

auth();

// check if subscriber has access to the flat
$flat_id = (int)@$postdata['flatId'];
if (!$flat_id) {
    response(422);
}
$flatIds = array_map( function($item) { return $item['flatId']; }, $subscriber['flats']);
$f = in_array($flat_id, $flatIds);
if (!$f) {
    response(404, false, i18n("mobile.404"));
}

// check number parameter
$number = $postdata['number'] ?? null;
if (!is_string($number) || trim($number) === '') {
    response(422);
}

require_once __DIR__ . "/helpers/converters.php";
$number = toLatin(trim($number));
$country_code = strtolower(trim((string)($postdata['countryCode'] ?? 'ru'))) ?: 'ru';

$households = loadBackend("households");
$households->removeFlatPlateNumber($flat_id, $number, $country_code);

response(204);
