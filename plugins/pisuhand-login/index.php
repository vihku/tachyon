<?php

require_once __DIR__.'/PisuhandRules.php';

/**
 * The pisuhand.ee login is the only login: the portal (epost.pisuhand.ee)
 * forwards the signed-in person in X-Pisuhand-User together with the shared
 * secret in X-Pisuhand-Proxy. ?PisuhandLogin logs in to that person's
 * mailboxes (first = main account, the rest = additional accounts, so the
 * account menu switches between them). Mailbox passwords stay on this server.
 *
 * Every account restored from a session cookie passes filter.account: without
 * the secret, for another person, or after a mailbox was taken away it is
 * refused, the session ends and the page logs in again for whoever is there.
 *
 * Settings, in <data>/pisuhand/ (php-fpm clears the environment): proxy-secret
 * (the portal's X-Pisuhand-Proxy value), mailboxes.json (person -> mailboxes,
 * from pisuhand tools/access.py) and passwords.json (mailbox -> password, from
 * vihku deploy/mail/webmail-passwords).
 */
class PisuhandLoginPlugin extends \Tachyon\Plugins\AbstractPlugin
{
	const
		NAME     = 'pisuhand.ee login',
		AUTHOR   = 'vihku',
		URL      = 'https://github.com/vihku/tachyon',
		VERSION  = '1.0',
		RELEASE  = '2026-12-07',
		REQUIRED = '2.36.1',
		CATEGORY = 'Login',
		LICENSE  = 'AGPL-3.0',
		DESCRIPTION = 'Logs the pisuhand.ee person in to their own mailboxes; no webmail login';

	const LOG = 'PisuhandLogin';

	private static bool $loggingIn = false;
	private static ?array $planCache = null;

	public function Init() : void
	{
		$this->addJs('js/auto-login.js');
		$this->addPartHook('PisuhandLogin', 'ServiceLogin');
		$this->addHook('filter.account', 'FilterAccount');
	}

	private static function dataDir() : string
	{
		return \rtrim(\getenv('PISUHAND_DATA_DIR') ?: '/var/lib/tachyon/pisuhand', '/');
	}

	private static function readJson(string $file) : array
	{
		$s = \is_readable($file) ? \file_get_contents($file) : false;
		$a = $s ? \json_decode($s, true) : null;
		return \is_array($a) ? $a : [];
	}

	private function header(string $name) : string
	{
		return \trim($this->Manager()->Actions()->Http()->GetHeader($name));
	}

	private function log(string $msg, int $level = \LOG_WARNING) : void
	{
		$oLogger = $this->Manager()->Actions()->Logger();
		$oLogger && $oLogger->Write($msg, $level, self::LOG);
	}

	/** The person behind this request, or '' when the request is not from the portal. */
	private function person() : string
	{
		$file = self::dataDir().'/proxy-secret';
		$expected = \is_readable($file) ? \trim((string) \file_get_contents($file)) : '';
		if (!PisuhandRules::secretOk($this->header('X-Pisuhand-Proxy'), $expected)) {
			return '';
		}
		return $this->header('X-Pisuhand-User');
	}

	/** @return array{main:?string, extra:list<string>, missing:list<string>} */
	private function planFor(string $person) : array
	{
		if (null === self::$planCache) {
			$dir = self::dataDir();
			$mailboxes = PisuhandRules::mailboxesFor($person, self::readJson("{$dir}/mailboxes.json"));
			self::$planCache = PisuhandRules::plan($mailboxes, self::readJson("{$dir}/passwords.json"));
		}
		return self::$planCache;
	}

	public function FilterAccount($oAccount) : void
	{
		if (\PHP_SAPI === 'cli' || !($oAccount instanceof \Tachyon\Model\Account)) {
			return;
		}
		$person = $this->person();
		$plan = '' === $person ? PisuhandRules::plan([], []) : $this->planFor($person);
		$isMain = $oAccount instanceof \Tachyon\Model\MainAccount;
		$stored = null;
		if ($isMain && !self::$loggingIn) {
			$stored = \array_keys($this->Manager()->Actions()->GetAccounts($oAccount));
		}
		if (!PisuhandRules::sessionOk($oAccount->Email(), $isMain, $plan, $stored)) {
			$this->log('refused '.($isMain ? 'main' : 'additional').' account '.$oAccount->Email()
				.' for '.('' === $person ? '(no portal person)' : $person));
			throw new \Tachyon\Exceptions\ClientException(\Tachyon\Notifications::AccountFilterError);
		}
	}

	private static function page(int $status, string $text) : bool
	{
		\MailSo\Base\Http::StatusHeader($status);
		\header('Content-Type: text/html; charset=utf-8');
		\header('Cache-Control: no-store');
		echo '<!DOCTYPE html><meta charset="utf-8"><title>E-post</title>'
			.'<p style="font:16px sans-serif;margin:3em auto;max-width:32em">'
			.\htmlspecialchars($text).'</p>';
		return true;
	}

	private static function closeImap(\Tachyon\Actions $oActions) : void
	{
		$oImap = $oActions->ImapClient();
		if ($oImap->IsConnected()) {
			try {
				$oImap->Logout();
			} catch (\Throwable $e) {
			}
			$oImap->Disconnect();
		}
	}

	public function ServiceLogin() : bool
	{
		$oActions = $this->Manager()->Actions();
		$oActions->Http()->ServerNoCache();

		$person = $this->person();
		if ('' === $person) {
			return self::page(403, 'Ava e-post aadressilt https://epost.pisuhand.ee');
		}
		$plan = $this->planFor($person);
		foreach ($plan['missing'] as $mailbox) {
			$this->log("no password for {$mailbox} ({$person}); skipped");
		}
		if (null === $plan['main']) {
			return self::page(403, 'Sul pole ühtegi postkasti. Küsi ligipääsu Augustilt.');
		}
		$passwords = self::readJson(self::dataDir().'/passwords.json');

		self::$loggingIn = true;
		try {
			// End whatever session this browser had (maybe another person's) first.
			// Restoring it runs FilterAccount, which may refuse it: that is fine here.
			try {
				$oActions->Logout(true);
			} catch (\Throwable $e) {
			}
			$oMain = $oActions->LoginProcess($plan['main'],
				new \Tachyon\Util\SensitiveString($passwords[$plan['main']]));
			$aAccounts = [];
			foreach ($plan['extra'] as $email) {
				try {
					// Each login uses the one shared IMAP connection; Tachyon's own "add
					// account" runs in a request of its own, so it is never still open there.
					self::closeImap($oActions);
					$oExtra = $oActions->LoginProcess($email,
						new \Tachyon\Util\SensitiveString($passwords[$email]), false);
					$aAccounts[$oExtra->Email()] = $oExtra->asTokenArray($oMain);
				} catch (\Throwable $e) {
					$this->log("additional account {$email} ({$person}) failed: ".\get_class($e));
				}
			}
			// Replaces the whole list, so a mailbox taken away is gone.
			$oActions->SetAccounts($oMain, $aAccounts);
		} catch (\Throwable $e) {
			$this->log("login of {$plan['main']} ({$person}) failed: ".\get_class($e), \LOG_ERR);
			return self::page(503, 'E-posti sisselogimine ebaõnnestus. Proovi mõne minuti pärast uuesti.');
		} finally {
			self::$loggingIn = false;
		}
		$this->log("{$person} logged in: {$plan['main']} + ".\count($aAccounts), \LOG_NOTICE);
		\MailSo\Base\Http::Location('./');
		return true;
	}
}
