<?php
// Synthetic multi-process regression; never run from a web request.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../ingest.php';
use function Portfolio\Commerce\{decode_order, ingest};

function order(int $id, string $date): array {
    $body = json_encode(['id'=>$id,'currency'=>'USD','total'=>'12.50','status'=>'processing','date_modified_gmt'=>$date], JSON_THROW_ON_ERROR);
    return decode_order($body, base64_encode(hash_hmac('sha256', $body, 'synthetic-test-key', true)), 'synthetic-test-key');
}
if (($argv[1] ?? '') === 'worker') {
    $counts = ['created'=>0,'duplicate'=>0,'updated'=>0,'stale'=>0,'conflict'=>0];
    for ($id=1; $id<=30; $id++) { $counts[ingest(order($id, $argv[3]), $argv[2])]++; }
    echo json_encode($counts, JSON_THROW_ON_ERROR);
    exit;
}
function check(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException($label); }
    echo "PASS: $label\n";
}
function workers(string $file, array $dates): array {
    $running=[]; $totals=['created'=>0,'duplicate'=>0,'updated'=>0,'stale'=>0,'conflict'=>0];
    try {
        foreach ($dates as $date) {
            $p=proc_open([PHP_BINARY,__FILE__,'worker',$file,$date], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
            if (!is_resource($p)) { throw new RuntimeException('Worker startup failed'); }
            fclose($pipes[0]); $running[]=[$p,$pipes[1],$pipes[2]];
        }
        foreach ($running as $i=>[$p,$out,$err]) {
            $raw=stream_get_contents($out); $errors=stream_get_contents($err);
            fclose($out); fclose($err); $exit=proc_close($p); unset($running[$i]);
            if ($exit!==0 || $errors!=='') { throw new RuntimeException('Worker failed: '.$errors); }
            foreach (json_decode($raw,true,16,JSON_THROW_ON_ERROR) as $key=>$value) { $totals[$key]+=$value; }
        }
        return $totals;
    } finally {
        foreach ($running as [$p,$out,$err]) { proc_terminate($p); fclose($out); fclose($err); proc_close($p); }
    }
}
$dir=sys_get_temp_dir().'/commerce-concurrency-'.bin2hex(random_bytes(8));
if (!mkdir($dir,0700)) { throw new RuntimeException('Cannot create fixture directory'); }
$file=$dir.'/orders.json';
try {
    $base='2026-01-01T00:00:00'; $new='2026-01-02T00:00:00';
    $first=workers($file,array_fill(0,4,$base));
    $state=json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR);
    check($first['created']===30 && $first['duplicate']===90 && count($state)===30,'four concurrent workers: 120 deliveries, 30 unique orders, 90 duplicates');
    $second=workers($file,[$new,$base,$new,$base]);
    $state=json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR);
    check(count($state)===30 && $second['updated']===30 && $second['created']===0 && $second['conflict']===0,'mixed-version concurrent replay retains exactly 30 records');
    check(count(array_filter($state,fn($row)=>$row['modified']===$new))===30,'newest version retained for every order');
} finally {
    foreach (glob($dir.'/*') as $path) { unlink($path); }
    rmdir($dir);
}
