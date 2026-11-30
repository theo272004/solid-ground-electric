<?php
/* Solid Ground Electric: job request mailer.
   Receives the form from index.html (multipart, with photos), emails it to the business
   with the photos attached, and sends the customer a confirmation. Replies are JSON. */

declare(strict_types=1);
define('SGE_MAILER', true);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function out(int $code, array $body): void { http_response_code($code); echo json_encode($body); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(405, ['ok' => false, 'error' => 'method']);
$cfg = require __DIR__ . '/mail-config.php';

/* Spam: honeypot field filled by bots -> pretend success */
if (!empty($_POST['_gotcha'])) out(200, ['ok' => true]);

/* Spam: max 5 requests per IP per hour */
$ip = $_SERVER['REMOTE_ADDR'] ?? '0';
$rl = sys_get_temp_dir() . '/sge_rl_' . md5($ip);
$hits = array_filter(is_file($rl) ? (array) json_decode((string) file_get_contents($rl), true) : [], fn($t) => $t > time() - 3600);
if (count($hits) >= 5) out(429, ['ok' => false, 'error' => 'rate']);
$hits[] = time(); @file_put_contents($rl, json_encode(array_values($hits)));

/* PHP turns spaces in field names into underscores ("Street address" -> "Street_address") */
$f = [];
foreach ($_POST as $k => $v) {
  if ($k === '_gotcha' || $k === '_subject' || is_array($v)) continue;
  $f[str_replace('_', ' ', $k)] = trim(mb_substr((string) $v, 0, 5000));
}
$need = ['Name', 'Mobile phone', 'Street address', 'Town', 'Description', 'Services'];
foreach ($need as $n) if (($f[$n] ?? '') === '') out(422, ['ok' => false, 'error' => 'missing ' . $n]);
$custEmail = filter_var($f['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: '';
$clean = fn(string $s) => trim(preg_replace('/[\r\n]+/', ' ', $s));   // no header injection
$ref = preg_match('/^SG-\d{4}$/', $f['Reference'] ?? '') ? $f['Reference'] : 'SG-' . random_int(1000, 9999);

/* Photos: images only, max 10, max 8 MB each */
$att = [];
if (!empty($_FILES['photos']['name']) && is_array($_FILES['photos']['name'])) {
  $fi = new finfo(FILEINFO_MIME_TYPE);
  foreach ($_FILES['photos']['name'] as $i => $name) {
    if (count($att) >= 10) break;
    if ($_FILES['photos']['error'][$i] !== UPLOAD_ERR_OK) continue;
    $tmp = $_FILES['photos']['tmp_name'][$i];
    if (!is_uploaded_file($tmp) || filesize($tmp) > 8 * 1024 * 1024) continue;
    $mime = $fi->file($tmp);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'image/gif'], true)) continue;
    $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string) $name)) ?: 'photo.jpg';
    $att[] = ['name' => sprintf('%s-%02d-%s', $ref, count($att) + 1, $safe), 'mime' => $mime, 'data' => file_get_contents($tmp)];
  }
}

/* ---- email to the business ---- */
$e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$order = ['Reference', 'Services', 'How soon', 'Name', 'Mobile phone', 'email', 'Best way to reach', 'Street address', 'Town',
          'Property type', 'Built', 'Main panel', 'Description', 'Found us via'];
$rows = ''; $text = '';
foreach ($order as $k) {
  if (($f[$k] ?? '') === '') continue;
  $label = $k === 'email' ? 'Email' : $k;
  $val = $k === 'Description' ? nl2br($e($f[$k])) : $e($f[$k]);
  if ($k === 'Mobile phone') $val = '<a href="tel:' . $e(preg_replace('/[^\d+]/', '', $f[$k])) . '">' . $val . '</a>';
  if ($k === 'email') $val = '<a href="mailto:' . $e($f[$k]) . '">' . $val . '</a>';
  $rows .= '<tr><td style="padding:8px 14px 8px 0;color:#6C706D;font:600 13px Arial;vertical-align:top;white-space:nowrap">' . $e($label)
         . '</td><td style="padding:8px 0;color:#161816;font:15px/1.5 Arial">' . $val . '</td></tr>';
  $text .= $label . ': ' . $f[$k] . "\n";
}
$urgent = stripos($f['How soon'] ?? '', 'Emergency') !== false;
$subject = ($urgent ? '[URGENT] ' : '') . 'Job request ' . $ref . ': ' . $clean($f['Services']) . ' · ' . $clean($f['Town']);
$maps = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($f['Street address'] . ', ' . $f['Town'] . ', ME');
$html = '<div style="max-width:640px;margin:0 auto;font-family:Arial,sans-serif">'
      . '<div style="background:#134A1B;color:#fff;padding:18px 22px;border-radius:10px 10px 0 0;font:700 18px Arial">New job request ' . $e($ref) . '</div>'
      . '<div style="border:1px solid #DAE5DB;border-top:0;padding:18px 22px;border-radius:0 0 10px 10px">'
      . '<table style="border-collapse:collapse;width:100%">' . $rows . '</table>'
      . '<p style="margin:18px 0 0;font:14px Arial"><a href="' . $e($maps) . '">Open the address in Google Maps</a> · '
      . count($att) . ' photo(s) attached</p></div></div>';
$text .= "\nMap: $maps\nPhotos attached: " . count($att) . "\n";

$toOwner = [
  'to' => $cfg['to'], 'bcc' => $cfg['bcc'] ?? '', 'subject' => $subject, 'html' => $html, 'text' => $text,
  'reply_to' => $custEmail ? [$custEmail, $clean($f['Name'])] : null, 'att' => $att,
];
if (!send_mail($cfg, $toOwner)) out(502, ['ok' => false, 'error' => 'send']);

/* ---- confirmation to the customer ---- */
if ($custEmail && !empty($cfg['autoreply'])) {
  $first = $e(explode(' ', $f['Name'])[0]);
  $ch = '<div style="max-width:560px;margin:0 auto;font:15px/1.6 Arial,sans-serif;color:#3B3F3C">'
      . '<p>Hi ' . $first . ',</p><p>Thanks for sending your job to Solid Ground Electric. I have your details'
      . (count($att) ? ' and photos' : '') . ' and will get back to you by the end of the next business day with a price, a question or two, or a time to come take a look.</p>'
      . '<p>Your reference is <b>' . $e($ref) . '</b>.</p>'
      . '<p>If it\'s urgent (no power, sparks, buzzing or a burning smell), please call or text <a href="tel:+12077131857">' . $e($cfg['phone']) . '</a> right away.</p>'
      . '<p>Isaac<br>Solid Ground Electric LLC<br>Licensed in Maine · LM50018167</p></div>';
  $ct = "Hi {$first},\n\nThanks for sending your job to Solid Ground Electric. I'll get back to you by the end of the next business day.\n"
      . "Your reference is {$ref}.\n\nUrgent? Call or text {$cfg['phone']}.\n\nIsaac\nSolid Ground Electric LLC";
  send_mail($cfg, ['to' => $custEmail, 'subject' => 'We got your request (' . $ref . ')', 'html' => $ch, 'text' => html_entity_decode($ct),
                   'reply_to' => [$cfg['to'], $cfg['from_name']], 'att' => []]);
}
out(200, ['ok' => true, 'ref' => $ref]);


/* ================= mail helpers ================= */

function enc_h(string $s): string { return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s; }

function build_mime(array $cfg, array $m, bool $withToSubject): array {
  $b1 = 'b1_' . bin2hex(random_bytes(8)); $b2 = 'b2_' . bin2hex(random_bytes(8));
  $h = [];
  $h[] = 'From: ' . enc_h($cfg['from_name']) . ' <' . $cfg['from'] . '>';
  if ($withToSubject) { $h[] = 'To: ' . $m['to']; $h[] = 'Subject: ' . enc_h($m['subject']); }
  if (!empty($m['reply_to'])) $h[] = 'Reply-To: ' . enc_h($m['reply_to'][1]) . ' <' . $m['reply_to'][0] . '>';
  $h[] = 'Date: ' . date('r');
  $h[] = 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($cfg['from'], '@'), 1) . '>';
  $h[] = 'MIME-Version: 1.0';
  $h[] = 'Content-Type: multipart/mixed; boundary="' . $b1 . '"';
  $body  = "--$b1\r\nContent-Type: multipart/alternative; boundary=\"$b2\"\r\n\r\n";
  $body .= "--$b2\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($m['text']));
  $body .= "--$b2\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($m['html']));
  $body .= "--$b2--\r\n";
  foreach ($m['att'] as $a) {
    $body .= "--$b1\r\nContent-Type: {$a['mime']}; name=\"{$a['name']}\"\r\nContent-Transfer-Encoding: base64\r\n"
           . "Content-Disposition: attachment; filename=\"{$a['name']}\"\r\n\r\n" . chunk_split(base64_encode($a['data']));
  }
  $body .= "--$b1--\r\n";
  return [$h, $body];
}

function send_mail(array $cfg, array $m): bool {
  $rcpts = [$m['to']]; if (!empty($m['bcc'])) $rcpts[] = $m['bcc'];
  if (empty($cfg['smtp_pass'])) {                         // fallback: PHP mail()
    [$h, $body] = build_mime($cfg, $m, false);
    if (!empty($m['bcc'])) $h[] = 'Bcc: ' . $m['bcc'];
    return @mail($m['to'], enc_h($m['subject']), $body, implode("\r\n", $h), '-f' . $cfg['from']);
  }
  [$h, $body] = build_mime($cfg, $m, true);
  return smtp_send($cfg, $rcpts, implode("\r\n", $h) . "\r\n\r\n" . $body);
}

function smtp_send(array $cfg, array $rcpts, string $data): bool {
  $port = (int) $cfg['smtp_port'];
  $host = ($port === 465 ? 'ssl://' : 'tcp://') . $cfg['smtp_host'] . ':' . $port;
  $s = @stream_socket_client($host, $errno, $err, 20);
  if (!$s) { error_log("SGE smtp connect: $err"); return false; }
  stream_set_timeout($s, 30);
  $read = function () use ($s) { $r = ''; while (($l = fgets($s, 1024)) !== false) { $r .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $r; };
  $cmd = function (string $c, array $okCodes) use ($s, $read) {
    if ($c !== '') fwrite($s, $c . "\r\n");
    $r = $read(); if (!in_array((int) substr($r, 0, 3), $okCodes, true)) throw new RuntimeException(trim($r));
    return $r;
  };
  try {
    $cmd('', [220]);
    $me = $_SERVER['SERVER_NAME'] ?? 'localhost';
    $cmd("EHLO $me", [250]);
    if ($port === 587) {
      $cmd('STARTTLS', [220]);
      stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
      $cmd("EHLO $me", [250]);
    }
    $cmd('AUTH LOGIN', [334]);
    $cmd(base64_encode($cfg['smtp_user']), [334]);
    $cmd(base64_encode($cfg['smtp_pass']), [235]);
    $cmd('MAIL FROM:<' . $cfg['from'] . '>', [250]);
    foreach ($rcpts as $r) $cmd('RCPT TO:<' . $r . '>', [250, 251]);
    $cmd('DATA', [354]);
    $data = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $data));
    $cmd($data . "\r\n.", [250]);
    $cmd('QUIT', [221]);
    fclose($s); return true;
  } catch (Throwable $t) {
    error_log('SGE smtp: ' . $t->getMessage()); @fclose($s); return false;
  }
}
