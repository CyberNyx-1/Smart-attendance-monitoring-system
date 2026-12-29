<?php
// Addresses phones can use to reach this server, best guess first.
// "localhost" would make a phone look for the server on itself.
require __DIR__ . '/../src/bootstrap.php';
require_admin();

$path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'], 2)), '/');
if (config('public_url') !== '') {
    $url = rtrim(config('public_url'), '/');
    json_out(['success' => true, 'addresses' => [['label' => $url, 'url' => $url . '/checkin.php']]]);
}

$ips = [];
// "Connecting" a UDP socket sends nothing, but shows which address the PC would use.
$socket = @stream_socket_client('udp://192.0.2.1:9', $errno, $error, 1);
if ($socket) {
    $ips[] = preg_replace('/:\d+$/', '', (string) stream_socket_get_name($socket, false));
}
// Then the Windows mobile hotspot, then any other adapter.
$others = gethostbynamel(gethostname()) ?: [];
usort($others, fn ($a, $b) => str_starts_with($b, '192.168.137.') <=> str_starts_with($a, '192.168.137.'));
$ips = array_values(array_unique(array_filter(
    [...$ips, ...$others],
    fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !preg_match('/^(0|127|169\.254)\./', $ip)
)));

$scheme = is_https() ? 'https' : 'http';
$port = (int) $_SERVER['SERVER_PORT'];
$suffix = $port === (is_https() ? 443 : 80) ? '' : ":$port";
json_out(['success' => true, 'addresses' => array_map(
    fn ($ip) => ['label' => $ip, 'url' => "$scheme://$ip$suffix$path/checkin.php"],
    $ips
)]);
