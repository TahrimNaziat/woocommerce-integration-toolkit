<?php
namespace Portfolio\Commerce;

/** Validate a WooCommerce order webhook before decoding or storing it. */
function decode_order(string $body, string $signature, string $secret): array {
    if ($secret === '' || strlen($body) > 65536 || !hash_equals(base64_encode(hash_hmac('sha256', $body, $secret, true)), $signature)) {
        throw new \InvalidArgumentException('Invalid signature or body size');
    }
    $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($data)) { throw new \InvalidArgumentException('Expected order object'); }
    $id = $data['id'] ?? null;
    $currency = $data['currency'] ?? null;
    $total = $data['total'] ?? null;
    $modified = $data['date_modified_gmt'] ?? null;
    $status = $data['status'] ?? null;
    if (!is_int($id) || $id <= 0 || !is_string($currency) || !preg_match('/\A[A-Z]{3}\z/', $currency) ||
        !is_string($total) || !preg_match('/\A\d{1,12}(?:\.\d{1,8})?\z/', $total) ||
        !is_string($status) || !preg_match('/\A[a-z0-9-]{1,40}\z/', $status) || !is_string($modified)) {
        throw new \InvalidArgumentException('Invalid order fields');
    }
    $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $modified, new \DateTimeZone('UTC'));
    if (!$date || $date->format('Y-m-d\TH:i:s') !== $modified) { throw new \InvalidArgumentException('Invalid UTC modification time'); }
    return ['id'=>$id, 'currency'=>$currency, 'total'=>$total, 'status'=>$status, 'modified'=>$modified];
}

/** One trusted source per state file. Caller must authenticate input via decode_order first. */
function ingest(array $order, string $file): string {
    // A separate stable lock inode protects the read/replace cycle across processes.
    $lock = fopen($file . '.lock', 'c');
    if (!$lock) { throw new \RuntimeException('Cannot open lock'); }
    $temp = null;
    try {
        if (!flock($lock, LOCK_EX)) { throw new \RuntimeException('Cannot lock state'); }
        $state = [];
        if (is_file($file)) {
            $raw = file_get_contents($file);
            if ($raw === false) { throw new \RuntimeException('Cannot read state'); }
            $state = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($state) || ($state !== [] && array_is_list($state))) { throw new \RuntimeException('Invalid state'); }
        }
        $key = 'order-' . $order['id'];
        $old = $state[$key] ?? null;
        if ($old !== null) {
            if (!is_array($old) || !isset($old['modified'])) { throw new \RuntimeException('Invalid stored order'); }
            $cmp = strcmp($order['modified'], $old['modified']);
            if ($cmp < 0) { return 'stale'; }
            if ($cmp === 0) { return $order === $old ? 'duplicate' : 'conflict'; }
        }
        $state[$key] = $order;
        $temp = tempnam(dirname($file), '.orders-');
        if ($temp === false) { throw new \RuntimeException('Cannot create temporary file'); }
        if (!chmod($temp, 0600)) { throw new \RuntimeException('Cannot protect state'); }
        $json = json_encode($state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n";
        if (file_put_contents($temp, $json) !== strlen($json) || !rename($temp, $file)) {
            throw new \RuntimeException('Cannot persist state');
        }
        $temp = null;
        return $old === null ? 'created' : 'updated';
    } finally {
        if (is_string($temp) && is_file($temp)) { unlink($temp); }
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
