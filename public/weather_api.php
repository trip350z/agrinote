<?php
// -----------------------------
//  weather_api.php
//  カレンダーの日付から天気・気温を取得
//  Open-Meteo（無料・APIキー不要）
// -----------------------------

header("Content-Type: application/json; charset=utf-8");

// 日付（YYYY-MM-DD）
$date = $_GET["date"] ?? null;
if (!$date) {
    echo json_encode(["error" => "date is required"]);
    exit;
}

// 長泉町の緯度・経度
$lat = 35.1234;
$lon = 138.8899;

// Open-Meteo API（過去・未来の天気対応）
$url = "https://api.open-meteo.com/v1/forecast?"
     . "latitude={$lat}&longitude={$lon}"
     . "&hourly=temperature_2m,weathercode"
     . "&start_date={$date}&end_date={$date}"
     . "&timezone=Asia/Tokyo";

$context = stream_context_create(['http' => ['timeout' => 10]]);
$json = @file_get_contents($url, false, $context);
$data = json_decode($json, true);

// データが取れない場合
if (!$data || empty($data["hourly"])) {
    echo json_encode(["weather" => "不明", "temp" => ""]);
    exit;
}

// 日本時間の選択日だけを対象に、10時に近い順で利用可能な値を探す。
// 同じ距離なら早い時刻を優先。片方だけ欠損した場合も各項目を補完する。
$candidates = [];
foreach ($data['hourly']['time'] ?? [] as $index => $time) {
    if (!is_string($time) || substr($time, 0, 10) !== $date ||
        !preg_match('/T([01][0-9]|2[0-3]):([0-5][0-9])$/', $time, $parts)) {
        continue;
    }
    $minutes = (int)$parts[1] * 60 + (int)$parts[2];
    $candidates[] = ['index' => $index, 'minutes' => $minutes, 'distance' => abs($minutes - 600)];
}
usort($candidates, function ($a, $b) {
    return ($a['distance'] <=> $b['distance']) ?: ($a['minutes'] <=> $b['minutes']);
});
$temperature = null;
$weatherCode = null;
foreach ($candidates as $candidate) {
    $index = $candidate['index'];
    $temp = $data['hourly']['temperature_2m'][$index] ?? null;
    $code = $data['hourly']['weathercode'][$index] ?? null;
    if ($temperature === null && is_numeric($temp)) $temperature = (float)$temp;
    if ($weatherCode === null && is_numeric($code)) $weatherCode = (int)$code;
    if ($temperature !== null && $weatherCode !== null) break;
}

// 天気コード → 日本語変換
function weatherText($code) {
    $map = [
        0 => "快晴",
        1 => "晴れ",
        2 => "薄曇り",
        3 => "曇り",
        45 => "霧",
        48 => "霧氷",
        51 => "霧雨",
        53 => "霧雨",
        55 => "霧雨",
        61 => "雨",
        63 => "雨",
        65 => "強い雨",
        71 => "雪",
        73 => "雪",
        75 => "強い雪",
        80 => "にわか雨",
        81 => "にわか雨",
        82 => "激しいにわか雨",
        95 => "雷雨",
        96 => "雷雨",
        99 => "激しい雷雨"
    ];
    return $map[$code] ?? "不明";
}

$result = [
    "weather" => $weatherCode === null ? '不明' : weatherText($weatherCode),
    "temp" => is_numeric($temperature) ? round((float)$temperature, 1) : ''
];

header("Content-Type: application/json; charset=utf-8");
echo json_encode($result);
