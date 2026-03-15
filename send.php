<?php
// Simple form handler for Blueboard PHP hosting
// Sends the request to info@autoperfektplus.cz and redirects back with status.

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header('Location: /?error=1');
  exit;
}

// Honeypot anti-spam
if (!empty($_POST['website'])) {
  header('Location: /?sent=1');
  exit;
}

$name  = trim($_POST['name'] ?? '');
$phone = trim($_POST['phone'] ?? '');
$email = trim($_POST['email'] ?? '');
$topic = trim($_POST['topic'] ?? '');
$msg   = trim($_POST['msg'] ?? '');

if ($name === '' || $phone === '' || $msg === '') {
  header('Location: /?error=1');
  exit;
}

$to = 'info@autoperfektplus.cz';
$subject = 'Poptávka PDR – ' . ($topic !== '' ? $topic : 'Obecně');

$body = "Dobrý den,\n\n" .
        "mám zájem o: " . ($topic !== '' ? $topic : '-') . "\n\n" .
        "Jméno: $name\n" .
        "Telefon: $phone\n" .
        "E-mail: " . ($email !== '' ? $email : '-') . "\n\n" .
        "Popis poškození:\n$msg\n\n" .
        "Děkuji.";

$headers = [];
$headers[] = 'From: Auto Perfekt plus <info@autoperfektplus.cz>';
$headers[] = 'Reply-To: ' . ($email !== '' ? $email : 'info@autoperfektplus.cz');
$headers[] = 'Content-Type: text/plain; charset=UTF-8';

$ok = mail($to, $subject, $body, implode("\r\n", $headers));

if ($ok) {
  header('Location: /?sent=1#kontakt');
  exit;
}

header('Location: /?error=1#kontakt');
exit;
