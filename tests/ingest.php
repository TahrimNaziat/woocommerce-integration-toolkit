<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../ingest.php';
use function Portfolio\Commerce\{decode_order, ingest};
function check(bool $ok, string $name): void { if (!$ok) { throw new RuntimeException($name); } echo "PASS: $name\n"; }
function payload(int $id, string $date = '2026-01-01T00:00:00', string $total = '12.50'): array {
    return ['id'=>$id,'date_modified_gmt'=>$date,'currency'=>'USD','total'=>$total,'status'=>'processing','billing'=>['email'=>'synthetic@example.test']];
}
function verified(array $p): array { $body = json_encode($p, JSON_THROW_ON_ERROR); return decode_order($body, base64_encode(hash_hmac('sha256',$body,'test-secret',true)), 'test-secret'); }
function rejects(callable $fn): bool { try { $fn(); return false; } catch (InvalidArgumentException|JsonException $e) { return true; } }
$dir = sys_get_temp_dir() . '/commerce-test-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) { throw new RuntimeException('Cannot create fixture directory'); }
$file = $dir . '/orders.json';
try {
    check(rejects(fn()=>decode_order('{}','invalid','test-secret')), 'invalid signature rejected');
    check(rejects(fn()=>verified(array_replace(payload(1),['date_modified_gmt'=>'2026-02-30T00:00:00']))), 'invalid calendar date rejected');
    check(rejects(fn()=>verified(array_replace(payload(1),['total'=>12.5]))), 'float total rejected');
    check(rejects(fn()=>verified(array_replace(payload(1),['id'=>0]))), 'invalid ID rejected');
    $created = $duplicates = 0;
    for ($i=1; $i<=30; $i++) { $created += ingest(verified(payload($i)), $file) === 'created' ? 1 : 0; }
    for ($i=1; $i<=30; $i++) { $duplicates += ingest(verified(payload($i)), $file) === 'duplicate' ? 1 : 0; }
    check($created === 30 && $duplicates === 30 && count(json_decode(file_get_contents($file), true)) === 30, '30 orders replayed: exactly 30 records');
    check(!str_contains(file_get_contents($file), 'synthetic@example.test'), 'customer data not stored');
    check(ingest(verified(payload(1,'2026-01-02T00:00:00','13.00')), $file) === 'updated', 'newer version updates order');
    $before = file_get_contents($file);
    check(ingest(verified(payload(1)), $file) === 'stale', 'older version ignored');
    check(ingest(verified(payload(1,'2026-01-02T00:00:00','99.99')), $file) === 'conflict', 'same timestamp divergent payload flagged');
    check(file_get_contents($file) === $before, 'stale and conflicting events do not mutate state');
    file_put_contents($file, '{broken');
    check(rejects(fn()=>ingest(verified(payload(31)), $file)), 'corrupt store fails closed');
    check(file_get_contents($file) === '{broken', 'corrupt store preserved for investigation');
} finally {
    foreach (glob($dir . '/*') as $path) { unlink($path); }
    rmdir($dir);
}
