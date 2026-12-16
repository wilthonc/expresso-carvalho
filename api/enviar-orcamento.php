<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

function respond(int $status, bool $success, string $message): void {
    http_response_code($status);
    echo json_encode(['success' => $success, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, false, 'Método não permitido.');
}

// Restringe origem para evitar abuso externo
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = [
    'https://carvalhotur.tur.br',
    'https://www.carvalhotur.tur.br',
];
if ($origin !== '' && !in_array($origin, $allowedOrigins, true)) {
    respond(403, false, 'Origem não autorizada.');
}

// Limite de requisições por IP (máx. 5 envios a cada 10 minutos)
$clientIp = $_SERVER['HTTP_CF_CONNECTING_IP']
    ?? $_SERVER['HTTP_X_FORWARDED_FOR']
    ?? $_SERVER['REMOTE_ADDR']
    ?? 'unknown';
$clientIp = trim(explode(',', (string)$clientIp)[0]);

$rateDir = sys_get_temp_dir() . '/ec_quote_rl';
if (!is_dir($rateDir)) {
    @mkdir($rateDir, 0700, true);
}
$rateFile = $rateDir . '/' . hash('sha256', $clientIp) . '.json';
$now = time();
$window = 600;
$maxRequests = 5;
$timestamps = [];
if (is_file($rateFile)) {
    $decoded = json_decode((string)@file_get_contents($rateFile), true);
    if (is_array($decoded)) {
        $timestamps = array_values(array_filter($decoded, fn($t) => is_int($t) && ($now - $t) < $window));
    }
}
if (count($timestamps) >= $maxRequests) {
    respond(429, false, 'Muitas tentativas em pouco tempo. Aguarde alguns minutos e tente novamente.');
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '', true);
if (!is_array($data)) {
    respond(400, false, 'Dados inválidos.');
}

// Honeypot anti-robô
$honey = trim((string)($data['botcheck'] ?? $data['_honey'] ?? ''));
if ($honey !== '') {
    respond(200, true, 'Solicitação recebida.');
}

$nome     = trim((string)($data['nome'] ?? ''));
$telefone = trim((string)($data['telefone'] ?? ''));
$email    = trim((string)($data['email'] ?? ''));
$servico  = trim((string)($data['servico'] ?? 'Orçamento'));
$mensagem = trim((string)($data['mensagem'] ?? ''));

if ($nome === '' || $telefone === '' || $email === '' || $mensagem === '') {
    respond(400, false, 'Por favor, preencha todos os campos obrigatórios.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(400, false, 'Informe um endereço de e-mail válido.');
}

// Evita header injection e textos excessivos
$nome     = mb_substr(preg_replace('/[\r\n]+/', ' ', $nome) ?? '', 0, 100);
$telefone = mb_substr(preg_replace('/[\r\n]+/', ' ', $telefone) ?? '', 0, 30);
$email    = mb_substr(preg_replace('/[\r\n]+/', '', $email) ?? '', 0, 120);
$servico  = mb_substr(preg_replace('/[\r\n]+/', ' ', $servico) ?? '', 0, 80);
$mensagem = mb_substr($mensagem, 0, 2000);

// Carrega credenciais SMTP fora da pasta pública
$configPath = '/etc/expressocarvalho-mail.php';
if (!is_readable($configPath)) {
    respond(500, false, 'Configuração de e-mail indisponível no servidor.');
}
$config = require $configPath;

$dt = new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
$dataHora = $dt->format('d/m/Y \à\s H:i');

$esc = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$msgHtml = nl2br($esc($mensagem));

$subjectText = "Novo Orçamento — {$servico} | {$nome}";

$plainBody = implode("\r\n", [
    "NOVA SOLICITAÇÃO DE ORÇAMENTO — EXPRESSO CARVALHO",
    "==================================================",
    "",
    "Nome: {$nome}",
    "Telefone / WhatsApp: {$telefone}",
    "E-mail: {$email}",
    "Serviço: {$servico}",
    "Data / Hora: {$dataHora}",
    "",
    "Detalhes da viagem:",
    $mensagem,
    "",
    "--------------------------------------------------",
    "Enviado pelo formulário oficial de carvalhotur.tur.br",
    "Responda este e-mail para falar diretamente com o cliente.",
]);

$htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <title>{$esc($subjectText)}</title>
</head>
<body style="margin:0;padding:0;background:#f4f7fb;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;color:#171a21;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f7fb;padding:24px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e3e8f0;">
          <tr>
            <td style="background:#14216b;padding:26px 28px;border-bottom:4px solid #5ec2f0;">
              <p style="margin:0 0 4px;font-size:12px;letter-spacing:1.6px;text-transform:uppercase;color:#5ec2f0;font-weight:700;">
                Expresso Carvalho • Site Oficial
              </p>
              <h1 style="margin:0;font-size:22px;line-height:1.25;color:#ffffff;font-weight:800;">
                Nova Solicitação de Orçamento
              </h1>
            </td>
          </tr>
          <tr>
            <td style="padding:26px 28px;">
              <p style="margin:0 0 18px;font-size:15px;line-height:1.55;color:#343b4a;">
                Olá! Um cliente enviou um pedido de orçamento pelo site <strong>carvalhotur.tur.br</strong>. Confira os dados abaixo:
              </p>

              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:14px;margin-bottom:20px;">
                <tr>
                  <td style="padding:10px 12px;background:#f4f7fb;border:1px solid #e3e8f0;font-weight:700;color:#14216b;width:34%;">Nome</td>
                  <td style="padding:10px 12px;background:#ffffff;border:1px solid #e3e8f0;color:#171a21;">{$esc($nome)}</td>
                </tr>
                <tr>
                  <td style="padding:10px 12px;background:#f4f7fb;border:1px solid #e3e8f0;font-weight:700;color:#14216b;">Telefone / WhatsApp</td>
                  <td style="padding:10px 12px;background:#ffffff;border:1px solid #e3e8f0;color:#171a21;">{$esc($telefone)}</td>
                </tr>
                <tr>
                  <td style="padding:10px 12px;background:#f4f7fb;border:1px solid #e3e8f0;font-weight:700;color:#14216b;">E-mail</td>
                  <td style="padding:10px 12px;background:#ffffff;border:1px solid #e3e8f0;">
                    <a href="mailto:{$esc($email)}" style="color:#1d2f8e;text-decoration:none;font-weight:600;">{$esc($email)}</a>
                  </td>
                </tr>
                <tr>
                  <td style="padding:10px 12px;background:#f4f7fb;border:1px solid #e3e8f0;font-weight:700;color:#14216b;">Tipo de Serviço</td>
                  <td style="padding:10px 12px;background:#ffffff;border:1px solid #e3e8f0;color:#171a21;">{$esc($servico)}</td>
                </tr>
                <tr>
                  <td style="padding:10px 12px;background:#f4f7fb;border:1px solid #e3e8f0;font-weight:700;color:#14216b;">Recebido em</td>
                  <td style="padding:10px 12px;background:#ffffff;border:1px solid #e3e8f0;color:#343b4a;">{$esc($dataHora)}</td>
                </tr>
              </table>

              <div style="background:#f8fafd;border-left:4px solid #d92b2b;border-radius:6px;padding:14px 16px;">
                <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:0.8px;text-transform:uppercase;color:#14216b;">
                  Detalhes da Viagem
                </p>
                <p style="margin:0;font-size:14px;line-height:1.6;color:#171a21;">{$msgHtml}</p>
              </div>

              <p style="margin:22px 0 0;font-size:13px;color:#60697d;">
                Dica: clique em <strong>Responder</strong> neste e-mail para retornar diretamente para <strong>{$esc($email)}</strong>.
              </p>
            </td>
          </tr>
          <tr>
            <td style="background:#f4f7fb;padding:14px 28px;border-top:1px solid #e3e8f0;text-align:center;font-size:12px;color:#60697d;">
              Expresso Carvalho Eireli ME • Guará, Brasília - DF • carvalhotur.tur.br
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

function smtpRead($socket): string {
    $data = '';
    while (($line = fgets($socket, 515)) !== false) {
        $data .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    return $data;
}

function smtpCmd($socket, string $cmd, array $expectedCodes): void {
    fwrite($socket, $cmd . "\r\n");
    $resp = smtpRead($socket);
    $code = (int)substr($resp, 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        throw new RuntimeException('SMTP error (' . $code . ')');
    }
}

function encodeHeader(string $value): string {
    return '=?UTF-8?B?' . base64_encode($value) . '?=';
}

try {
    $host = (string)$config['host'];
    $port = (int)$config['port'];
    $user = (string)$config['user'];
    $pass = (string)$config['pass'];
    $to   = (string)$config['to'];
    $fromName = (string)($config['from_name'] ?? 'Site Expresso Carvalho');

    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    $socket = @stream_socket_client(
        "ssl://{$host}:{$port}",
        $errno,
        $errstr,
        15,
        STREAM_CLIENT_CONNECT,
        $context
    );
    if (!$socket) {
        throw new RuntimeException("Falha ao conectar SMTP: {$errstr} ({$errno})");
    }
    stream_set_timeout($socket, 15);

    $greeting = smtpRead($socket);
    if ((int)substr($greeting, 0, 3) !== 220) {
        throw new RuntimeException('Saudação SMTP inválida.');
    }

    smtpCmd($socket, 'EHLO carvalhotur.tur.br', [250]);
    smtpCmd($socket, 'AUTH LOGIN', [334]);
    smtpCmd($socket, base64_encode($user), [334]);
    smtpCmd($socket, base64_encode($pass), [235]);
    smtpCmd($socket, "MAIL FROM:<{$user}>", [250]);
    smtpCmd($socket, "RCPT TO:<{$to}>", [250, 251]);
    smtpCmd($socket, 'DATA', [354]);

    $boundary = 'ec_' . bin2hex(random_bytes(12));
    $headers = [
        'Date: ' . date(DATE_RFC2822),
        'From: ' . encodeHeader($fromName) . " <{$user}>",
        "To: <{$to}>",
        'Reply-To: ' . encodeHeader($nome) . " <{$email}>",
        'Subject: ' . encodeHeader($subjectText),
        'MIME-Version: 1.0',
        "Content-Type: multipart/alternative; boundary=\"{$boundary}\"",
    ];

    $mime = implode("\r\n", $headers) . "\r\n\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($plainBody)) . "\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($htmlBody)) . "\r\n"
        . "--{$boundary}--\r\n.";

    // Dot-stuffing not needed because base64 never starts with '.'
    smtpCmd($socket, $mime, [250]);
    fwrite($socket, "QUIT\r\n");
    fclose($socket);

    $timestamps[] = $now;
    @file_put_contents($rateFile, json_encode($timestamps));

    respond(200, true, 'Orçamento enviado com sucesso! Em breve entraremos em contato.');
} catch (Throwable $e) {
    error_log('[ExpressoCarvalho Mail] ' . $e->getMessage());
    respond(500, false, 'Não foi possível enviar o e-mail agora. Tente novamente ou use o WhatsApp ao lado.');
}
