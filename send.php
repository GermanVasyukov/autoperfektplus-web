<?php
declare(strict_types=1);

const RECIPIENT = 'info@autoperfektplus.cz';
const MAX_FILES = 6;
const MAX_FILE_SIZE = 5242880;
const MAX_TOTAL_SIZE = 26214400;

function respond(int $status, string $message): never
{
    http_response_code($status);
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $status < 400, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        $safe = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo '<!doctype html><html lang="cs"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>APplus</title><body style="font:16px system-ui;max-width:680px;margin:60px auto;padding:20px"><h1>APplus</h1><p>' . $safe . '</p><p><a href="index.html#kontakt">Zpět na web</a></p></body></html>';
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['health'])) {
    respond(200, 'Formulář je připraven.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, 'Tato adresa přijímá pouze odeslaný formulář.');
}

if (trim((string)($_POST['website'] ?? '')) !== '') {
    respond(200, 'Děkujeme, poptávka byla odeslána.');
}

$startedAt = filter_var($_POST['form_started_at'] ?? null, FILTER_VALIDATE_INT);
if ($startedAt && ((int)(microtime(true) * 1000) - $startedAt) < 1500) {
    respond(429, 'Formulář byl odeslán příliš rychle. Zkuste to prosím znovu.');
}

$name = trim((string)($_POST['name'] ?? ''));
$phone = trim((string)($_POST['phone'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$car = trim((string)($_POST['car'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));

if ($name === '' || mb_strlen($name) > 100 || $phone === '' || mb_strlen($phone) > 40 || !isset($_POST['consent'])) {
    respond(422, 'Vyplňte prosím jméno, telefon a potvrďte souhlas.');
}
if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150)) {
    respond(422, 'Zkontrolujte prosím e-mailovou adresu.');
}
if (mb_strlen($car) > 100 || mb_strlen($message) > 1500) {
    respond(422, 'Některé zadané údaje jsou příliš dlouhé.');
}

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rateFile = sys_get_temp_dir() . '/applus_form_' . hash('sha256', $ip);
if (is_file($rateFile) && time() - (int)@filemtime($rateFile) < 20) {
    respond(429, 'Další poptávku můžete odeslat za několik sekund.');
}
@touch($rateFile);

$allowedTypes = [
    'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
    'image/heic' => 'heic', 'image/heif' => 'heif',
];
$attachments = [];
$totalSize = 0;
$files = $_FILES['photos'] ?? null;
if ($files && is_array($files['name'] ?? null)) {
    $fileCount = count(array_filter($files['name'], static fn($name) => $name !== ''));
    if ($fileCount > MAX_FILES) respond(422, 'Vyberte nejvýše 6 fotografií.');
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($files['name'] as $index => $originalName) {
        if ($originalName === '') continue;
        $error = (int)($files['error'][$index] ?? UPLOAD_ERR_NO_FILE);
        $size = (int)($files['size'][$index] ?? 0);
        $tmp = (string)($files['tmp_name'][$index] ?? '');
        if ($error !== UPLOAD_ERR_OK || $size <= 0 || $size > MAX_FILE_SIZE || !is_uploaded_file($tmp)) {
            respond(422, 'Jednu z fotografií se nepodařilo načíst nebo je větší než 5 MB.');
        }
        $totalSize += $size;
        if ($totalSize > MAX_TOTAL_SIZE) respond(422, 'Celková velikost fotografií je příliš velká.');
        $mime = $finfo->file($tmp);
        if (!isset($allowedTypes[$mime])) respond(422, 'Povolené jsou pouze fotografie JPG, PNG, WebP nebo HEIC.');
        $attachments[] = ['path' => $tmp, 'name' => 'foto-' . (count($attachments) + 1) . '.' . $allowedTypes[$mime], 'type' => $mime];
    }
}

$clean = static fn(string $value): string => str_replace(["\r", "\0"], '', $value);
$body = "Nová poptávka z webu APplus\n\n"
    . "Jméno: " . $clean($name) . "\n"
    . "Telefon: " . $clean($phone) . "\n"
    . "E-mail: " . ($email !== '' ? $clean($email) : 'neuveden') . "\n"
    . "Vůz: " . ($car !== '' ? $clean($car) : 'neuveden') . "\n\n"
    . "Popis:\n" . ($message !== '' ? $clean($message) : 'neuveden') . "\n\n"
    . "Počet fotografií: " . count($attachments) . "\n"
    . "IP: " . $clean($ip) . "\n";

$boundary = '=_APplus_' . bin2hex(random_bytes(16));
$headers = [
    'MIME-Version: 1.0',
    'From: APplus web <info@autoperfektplus.cz>',
    'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
];
if ($email !== '') $headers[] = 'Reply-To: ' . $email;

$mailBody = '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $body . "\r\n";
foreach ($attachments as $attachment) {
    $content = chunk_split(base64_encode((string)file_get_contents($attachment['path'])));
    $mailBody .= '--' . $boundary . "\r\nContent-Type: " . $attachment['type'] . '; name="' . $attachment['name'] . "\"\r\nContent-Disposition: attachment; filename=\"" . $attachment['name'] . "\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $content . "\r\n";
}
$mailBody .= '--' . $boundary . "--\r\n";

$subject = '=?UTF-8?B?' . base64_encode('Nová poptávka z webu APplus') . '?=';
if (!mail(RECIPIENT, $subject, $mailBody, implode("\r\n", $headers))) {
    respond(500, 'Poptávku se nepodařilo odeslat. Zavolejte nám prosím na +420 731 473 473.');
}

respond(200, 'Děkujeme. Poptávka byla odeslána a brzy se vám ozveme.');
