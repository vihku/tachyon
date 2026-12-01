<?php

// Run with: php test/smtp-future-release.php
// Scheduled send (vihku fork): MAIL FROM carries RFC 4865 HOLDUNTIL so the SMTP
// server holds the message. It is sent even when FUTURERELEASE was not
// advertised, because Stalwart only advertises it after AUTH and EHLO is not
// repeated then; a server without it refuses the parameter instead of sending.
spl_autoload_register(static function (string $class): void {
	$base = dirname(__DIR__).'/tachyon/v/0.0.0/app/libraries/';
	$file = str_starts_with($class, 'Tachyon\\Util\\')
		? $base.'tachyon_util/'.strtolower(str_replace('\\', '/', substr($class, 13))).'.php'
		: $base.str_replace('\\', '/', $class).'.php';
	if (is_file($file)) {
		require_once $file;
	}
});

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

// RFC 3339 UTC date-time
check(' HOLDUNTIL=2026-12-02T08:00:00Z' === \MailSo\Smtp\SmtpClient::FutureReleaseParam(1796198400),
	'HOLDUNTIL format: '.\MailSo\Smtp\SmtpClient::FutureReleaseParam(1796198400));

// A client that records what it would write and answers every command with 250
$client = new class extends \MailSo\Smtp\SmtpClient {
	public array $sent = [];
	public function IsConnected(bool $bThrowExceptionOnFalse = false) : bool { return true; }
	protected function sendRaw(string $sRaw, bool $bWriteToLog = true, string $sFakeRaw = '') : void { $this->sent[] = $sRaw; }
	protected function getNextBuffer(?int $iReadLen = null) : ?string { return "250 2.1.0 OK\r\n"; }
};

$client->MailFrom('info@example.com', 0, false, false, '', 1796198400);
$cmd = end($client->sent);
check(str_starts_with($cmd, 'MAIL FROM:<info@example.com>'), "unexpected command: {$cmd}");
check(str_contains($cmd, ' HOLDUNTIL=2026-12-02T08:00:00Z'), "HOLDUNTIL missing: {$cmd}");

// No schedule: no HOLDUNTIL
$client->MailFrom('info@example.com');
$cmd = end($client->sent);
check(!str_contains($cmd, 'HOLDUNTIL'), "HOLDUNTIL sent without a schedule: {$cmd}");

echo "smtp-future-release: ok\n";
