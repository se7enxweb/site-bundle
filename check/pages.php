<?php
// pages.php BASE LOGIN DISABLEDLOGIN DB: the pages for a forgotten password and for the activation, wrong and right key
declare(strict_types=1);
[$self, $base, $login, $off, $file] = $argv; $db = new PDO('sqlite:' . $file);
$curl = curl_init(); curl_setopt_array($curl, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 180]);
$get = function (string $path, ?array $form = null) use ($curl, $base): string {
    curl_setopt_array($curl, $form === null ? [CURLOPT_HTTPGET => true, CURLOPT_URL => $base . $path] : [CURLOPT_POSTFIELDS => http_build_query($form), CURLOPT_URL => $base . $path]);
    $h = (string) curl_exec($curl); preg_match('~<!--(.*?)-->~s', $h, $m); preg_match('~<title>(.*?)</title>~s', $h, $t); $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    echo '  ', $form === null ? 'GET ' : 'POST ', preg_replace('~[0-9a-f]{32}~', '<key>', $path), ': ', $code, ' ', $code >= 400 ? substr(trim(html_entity_decode($m[1] ?? $t[1] ?? '')), 0, 260) : trim($t[1] ?? ''), "\n";
    return $h;
};
$token = function (string $h): array { preg_match('~name="form\[_token\]"[^>]*value="([^"]*)"|value="([^"]*)"[^>]*name="form\[_token\]"~', $h, $m); return ['_token' => $m[1] ?: ($m[2] ?? '')]; };
$key = function (string $login) use ($db): string {
    foreach (['ibexa_user_accountkey', 'ezuser_accountkey'] as $t) { try { $k = $db->query("SELECT k.hash_key FROM $t k JOIN ibexa_user u ON u.contentobject_id = k.user_id WHERE u.login = " . $db->quote($login) . ' ORDER BY k.id DESC')?->fetchColumn(); echo "  key in $t: ", $k ? 'yes' : 'no', "\n"; if ($k) { return $k; } } catch (PDOException) { echo "  $t: no such table\n"; } }
    return '';
};
foreach (['/user/forgotpassword' => $login, '/user/activate' => $off] as $path => $who) {
    $h = $get($path); $get($path, ['form' => ['email' => $who . '@example.com'] + (str_contains($h, 'form[_token]') ? $token($h) : [])]);
    $get($path . '/' . md5('wrong')); $k = $key($who); if ($k === '') { continue; }
    $h = $get($path . '/' . $k);
    if ($path === '/user/forgotpassword') { $p = 'Bb2!' . bin2hex(random_bytes(8)); $get($path . '/' . $k, ['form' => ['password' => ['first' => $p, 'second' => $p]] + $token($h)]); }
    $key($who); echo '  enabled: ', $db->query('SELECT s.is_enabled FROM ibexa_user_setting s JOIN ibexa_user u ON u.contentobject_id = s.user_id WHERE u.login = ' . $db->quote($who))->fetchColumn(), "\n";
}
