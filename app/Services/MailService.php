<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;

/**
 * Dependency-free transactional mailer: SMTP (TLS/SSL) or a log driver for
 * local development. All messages are HTML with a plain-text alternative.
 */
final class MailService
{
    public function send(string $to, string $subject, string $htmlBody, ?string $replyTo = null): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Logger::warning('mail', 'Invalid recipient', ['to' => $to]);
            return false;
        }

        $fromAddress = (string) Config::get('app.mail.from_address', 'no-reply@localhost');
        $fromName = (string) Config::get('app.mail.from_name', 'Veltron Digital');
        $driver = (string) Config::get('app.mail.driver', 'log');

        if ($driver === 'log') {
            $entry = [
                'time' => date('c'),
                'to' => $to,
                'subject' => $subject,
                'body' => $htmlBody,
            ];
            @file_put_contents(
                BASE_PATH . '/storage/logs/mail.log',
                json_encode($entry, JSON_UNESCAPED_SLASHES) . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
            return true;
        }

        try {
            return $this->smtpSend($to, $subject, $htmlBody, $fromAddress, $fromName, $replyTo);
        } catch (\Throwable $e) {
            Logger::error('mail', 'SMTP delivery failed', ['exception' => $e->getMessage()]);
            return false;
        }
    }

    public function template(string $heading, array $paragraphs, ?array $cta = null, ?string $footer = null): string
    {
        $body = '';
        foreach ($paragraphs as $paragraph) {
            $body .= '<p style="margin:0 0 16px;color:#4b5563;font-size:15px;line-height:1.7">' . $paragraph . '</p>';
        }
        $button = '';
        if ($cta !== null && isset($cta['label'], $cta['url'])) {
            $button = '<p style="margin:26px 0"><a href="' . e($cta['url']) . '" style="background:#246BFD;color:#ffffff;'
                . 'text-decoration:none;padding:13px 24px;border-radius:10px;font-weight:600;display:inline-block">'
                . e($cta['label']) . '</a></p>';
        }
        return '<!doctype html><html><body style="margin:0;background:#f5f7fc;padding:32px 16px;font-family:Segoe UI,Arial,sans-serif">'
            . '<table width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden">'
            . '<tr><td style="background:#101B35;padding:22px 28px;color:#ffffff;font-size:18px;font-weight:700">Veltron Digital</td></tr>'
            . '<tr><td style="padding:32px 28px">'
            . '<h1 style="margin:0 0 18px;font-size:22px;color:#101B35">' . e($heading) . '</h1>'
            . $body . $button
            . '<p style="margin:26px 0 0;color:#9ca3af;font-size:12px;line-height:1.6">'
            . ($footer ?? 'If you did not request this message you can safely ignore it.') . '</p>'
            . '</td></tr>'
            . '<tr><td style="padding:18px 28px;background:#f9fafb;color:#9ca3af;font-size:12px">'
            . 'Veltron Digital — Your Digital World. One Powerful Platform.'
            . '</td></tr></table></body></html>';
    }

    private function smtpSend(string $to, string $subject, string $htmlBody, string $fromAddress, string $fromName, ?string $replyTo): bool
    {
        $host = (string) Config::get('app.mail.host', '');
        $port = (int) Config::get('app.mail.port', 587);
        $username = (string) Config::get('app.mail.username', '');
        $password = (string) Config::get('app.mail.password', '');
        $encryption = strtolower((string) Config::get('app.mail.encryption', 'tls'));

        if ($host === '') {
            Logger::error('mail', 'SMTP host is not configured');
            return false;
        }

        $transport = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
        $socket = @stream_socket_client($transport . $host . ':' . $port, $errno, $errstr, 15);
        if ($socket === false) {
            throw new \RuntimeException('Connection failed: ' . $errstr);
        }
        stream_set_timeout($socket, 20);

        $read = function () use ($socket): string {
            $data = '';
            while (($line = fgets($socket, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };
        $write = static function (string $command) use ($socket): void {
            fwrite($socket, $command . "\r\n");
        };
        $expect = static function (string $response, string $code): void {
            if (!str_starts_with(trim($response), $code)) {
                throw new \RuntimeException('SMTP error: ' . trim($response));
            }
        };

        $expect($read(), '220');
        $write('EHLO ' . (parse_url((string) Config::get('app.url', 'localhost'), PHP_URL_HOST) ?: 'localhost'));
        $read();

        if ($encryption === 'tls') {
            $write('STARTTLS');
            $expect($read(), '220');
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new \RuntimeException('Unable to start TLS.');
            }
            $write('EHLO localhost');
            $read();
        }

        if ($username !== '') {
            $write('AUTH LOGIN');
            $expect($read(), '334');
            $write(base64_encode($username));
            $expect($read(), '334');
            $write(base64_encode($password));
            $expect($read(), '235');
        }

        $write('MAIL FROM:<' . $fromAddress . '>');
        $expect($read(), '250');
        $write('RCPT TO:<' . $to . '>');
        $expect($read(), '250');
        $write('DATA');
        $expect($read(), '354');

        $boundary = 'vd_' . bin2hex(random_bytes(8));
        $headers = [
            'From: ' . $this->encodeHeader($fromName) . ' <' . $fromAddress . '>',
            'To: <' . $to . '>',
            'Subject: ' . $this->encodeHeader($subject),
            'Date: ' . date('r'),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (parse_url((string) Config::get('app.url', 'localhost'), PHP_URL_HOST) ?: 'localhost') . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        if ($replyTo !== null && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers[] = 'Reply-To: <' . $replyTo . '>';
        }

        $message = implode("\r\n", $headers) . "\r\n\r\n"
            . '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
            . strip_tags(str_replace(['<br>', '</p>'], "\n", $htmlBody)) . "\r\n"
            . '--' . $boundary . "\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n"
            . $htmlBody . "\r\n"
            . '--' . $boundary . "--\r\n.";

        $write($message);
        $expect($read(), '250');
        $write('QUIT');
        fclose($socket);
        return true;
    }

    private function encodeHeader(string $value): string
    {
        return preg_match('/[^\x20-\x7E]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
    }
}
