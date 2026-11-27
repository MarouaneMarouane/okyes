<?php
function okyes_logistics($input, $days) {
    if (!in_array($input['quote_version'] ?? '', array('gammes-v3','gammes-v4'), true)) return null;
    $config = json_decode(file_get_contents(__DIR__.'/assets/data/logistics.json'), true);
    if (!is_array($config) || empty($config['cities'])) throw new RuntimeException('Logistique indisponible.');
    $normalize = function($text) {
        $text = strtr((string)$text, array('è'=>'e','é'=>'e','ê'=>'e','ë'=>'e','È'=>'e','É'=>'e','Ê'=>'e','à'=>'a','â'=>'a','À'=>'a','Â'=>'a','î'=>'i','ï'=>'i','Î'=>'i','Ï'=>'i','ô'=>'o','Ô'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c'));
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($text)));
    };
    $location = ' '.$normalize($input['location'] ?? '').' ';
    $matches = array();
    foreach ($config['cities'] as $city) foreach (array_merge(array($city['city']), $city['aliases']) as $name) {
        if (strpos($location, ' '.$normalize($name).' ') !== false) { $matches[] = $city; break; }
    }
    $city = count($matches) === 1 ? $matches[0] : null;
    $nights = $city && $city['city'] === 'Casablanca' ? 0 : ($days === null ? null : max(0, $days-1));
    $lodging = $nights === null ? null : $nights*$config['lodgingPerNight'];
    return array('city'=>$city ? $city['city'] : null, 'distanceKm'=>$city ? $city['distanceKm'] : null,
        'transportHT'=>$city ? $city['transportHT'] : null, 'nights'=>$nights, 'lodgingHT'=>$lodging,
        'totalHT'=>$city && $lodging !== null ? $city['transportHT']+$lodging : null);
}
