<?php
/**
 * จำลอง gateway (แทน Node-RED + มิเตอร์) เพื่อทดสอบฝั่งเซิร์ฟเวอร์ครบวงจร
 *   php tools/fake_gateway.php http://localhost:8080 <GATEWAY_KEY> CAMP-01 [Wh ต่อรอบ=250] [กำลังไฟ W=2000]
 * วนทุก 2 วินาที: ดึงคำสั่ง -> ทำตามคำสั่ง -> "ใช้ไฟ" -> ส่ง batch (readings/events/heartbeat)
 * กดหยุดด้วย Ctrl+C
 */
if ($argc < 4) { fwrite(STDERR, "usage: php fake_gateway.php BASE_URL KEY SOCKET_CODE [whPerTick] [powerW]\n"); exit(1); }
[$_, $base, $key, $code] = $argv;
$step  = (int) ($argv[4] ?? 250);
$power = (int) ($argv[5] ?? 2000);
$base  = rtrim($base, '/') . '/api/gateway/v1';

$meter = 1000000;           // Wh สะสมของมิเตอร์จำลอง
$relay = 'off';
$rental = null;             // ['id','start','credited']
$events = [];
$lastUlid = ['t' => 0, 'r' => array_fill(0, 16, 0)];

function ulid(array &$last): string {                        // monotonic เหมือนฝั่ง Node-RED
    $C = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    $t = (int) floor(microtime(true) * 1000);
    if ($t <= $last['t']) { $t = $last['t']; for ($i = 15; $i >= 0; $i--) { if ($last['r'][$i] < 31) { $last['r'][$i]++; break; } $last['r'][$i] = 0; } }
    else { for ($i = 0; $i < 16; $i++) $last['r'][$i] = random_int(0, 31); }
    $last['t'] = $t; $s = ''; $x = $t;
    for ($i = 0; $i < 10; $i++) { $s = $C[$x % 32] . $s; $x = intdiv($x, 32); }
    foreach ($last['r'] as $n) $s .= $C[$n];
    return $s;
}
function api(string $method, string $url, string $key, ?array $body = null): array {
    $opts = ['http' => ['method' => $method, 'ignore_errors' => true, 'timeout' => 8,
        'header' => "Authorization: Bearer $key\r\nAccept: application/json\r\n" . ($body ? "Content-Type: application/json\r\n" : ''),
        'content' => $body ? json_encode($body) : '']];
    $raw = @file_get_contents($url, false, stream_context_create($opts));
    preg_match('#HTTP/\S+\s+(\d+)#', $http_response_header[0] ?? '', $m);
    return [(int) ($m[1] ?? 0), json_decode((string) $raw, true)];
}
function ack(array &$events, array $cmd, string $result, array $extra = []): void {
    $events[] = ['type' => 'command_ack', 'command_id' => $cmd['command_id'], 'socket_code' => $cmd['socket_code'],
                 'rental_id' => $cmd['rental_id'], 'result' => $result, 'measured_at' => gmdate('Y-m-d\TH:i:s\Z')] + $extra;
}

[$st, $sync] = api('GET', "$base/sync-state", $key);
echo "sync-state HTTP $st: " . ($st === 200 ? count($sync['sockets']) . " sockets\n" : json_encode($sync) . "\n");
if ($st !== 200) exit(1);

while (true) {
    [$st, $res] = api('GET', "$base/commands?limit=20", $key);
    foreach (($st === 200 ? $res['commands'] : []) as $c) {
        if ($c['socket_code'] !== $code) continue;
        echo "  << command {$c['type']} " . json_encode($c['payload']) . "\n";
        if ($c['type'] === 'relay_on') {
            $relay = 'on';
            $rental = ['id' => $c['rental_id'], 'start' => $meter, 'credited' => (int) $c['payload']['credited_wh']];
            ack($events, $c, 'ok', ['relay_actual' => 'on', 'reading_wh' => $meter]);
        } elseif ($c['type'] === 'set_quota') {
            if ($rental) $rental['credited'] = (int) $c['payload']['credited_wh'];
            ack($events, $c, 'ok');
        } elseif ($c['type'] === 'relay_off') {
            $relay = 'off'; ack($events, $c, 'ok', ['relay_actual' => 'off', 'reading_wh' => $meter]);
        }
        usleep(2000);
    }

    if ($relay === 'on' && $rental) {
        $meter += $step;
        $used = $meter - $rental['start']; $remaining = $rental['credited'] - $used;
        $margin = max(5, $power * 5 / 3600);
        echo sprintf("  meter=%d Wh used=%d remaining=%d (margin %.1f)\n", $meter, $used, $remaining, $margin);
        if ($remaining <= $margin) {
            $relay = 'off';
            usleep(2000);
            $events[] = ['type' => 'cutoff', 'socket_code' => $code, 'rental_id' => $rental['id'], 'reason' => 'quota',
                         'reading_wh' => $meter, 'used_wh' => $used, 'remaining_wh' => $remaining, 'measured_at' => gmdate('Y-m-d\TH:i:s\Z')];
            echo "  >> CUTOFF (quota)\n"; $rental = null;
        }
    }

    $readings = [];
    if ($rental) $readings[] = ['event_id' => ulid($lastUlid), 'socket_code' => $code, 'rental_id' => $rental['id'],
                                'reading_wh' => $meter, 'power_w' => $power, 'measured_at' => gmdate('Y-m-d\TH:i:s\Z')];
    foreach ($events as &$e) { if (!isset($e['event_id'])) $e = ['event_id' => ulid($lastUlid)] + $e; } unset($e);   // ส่งซ้ำต้องใช้ event_id เดิม

    [$st, $r] = api('POST', "$base/batch", $key, ['sent_at' => gmdate('Y-m-d\TH:i:s\Z'), 'readings' => $readings, 'events' => $events,
        'heartbeat' => [$code => ['relay' => $relay, 'reading_wh' => $meter, 'power_w' => $relay === 'on' ? $power : 0,
                                  'unavailable' => false, 'rental_id' => $rental['id'] ?? null]]]);
    if ($st >= 200 && $st < 300) { if ($events) echo "  >> batch HTTP $st " . json_encode($r) . "\n"; $events = []; }
    else echo "  !! batch HTTP $st " . json_encode($r) . " (จะลองส่งใหม่)\n";
    sleep(2);
}
