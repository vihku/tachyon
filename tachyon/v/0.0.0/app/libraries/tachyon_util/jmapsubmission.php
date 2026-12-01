<?php

namespace Tachyon\Util;

/**
 * vihku: scheduled send over JMAP (RFC 8620/8621 EmailSubmission).
 *
 * It signs in with the user's own mail credentials and only ever uses that
 * user's primary account, so a user can list and cancel only their own
 * scheduled messages; the webmail needs no admin rights on the mail server.
 *
 * The URLs in the JMAP session are ignored: the server advertises its public
 * name, while the webmail reaches it on an internal address (`$sBaseUrl`).
 */
class JmapSubmission
{
	private const USING = [
		'urn:ietf:params:jmap:core',
		'urn:ietf:params:jmap:mail',
		'urn:ietf:params:jmap:submission',
	];

	private string $sBase;
	private string $sUser;
	private string $sPass;
	private ?string $sAccountId = null;
	private ?array $aRoles = null;

	public function __construct(string $sBaseUrl, string $sUser,
		#[\SensitiveParameter]
		string $sPass)
	{
		$this->sBase = \rtrim($sBaseUrl, '/');
		$this->sUser = $sUser;
		$this->sPass = $sPass;
	}

	/**
	 * Files the message in Sent and asks the server to send it at $iSendAt.
	 * $rRaw is the message exactly as recipients get it (no Bcc header);
	 * $aRcpt are all envelope recipients, Bcc included.
	 *
	 * @return array{id: string, sendAt: string}
	 */
	public function Schedule($rRaw, string $sFrom, array $aRcpt, int $iSendAt) : array
	{
		$sAccount = $this->accountId();
		$sIdentity = $this->identityFor($sFrom);
		$sSent = $this->mailboxByRole('sent');

		\rewind($rRaw);
		$aUpload = $this->http('POST', "/jmap/upload/{$sAccount}/", \stream_get_contents($rRaw),
			['Content-Type' => 'message/rfc822']);
		if (empty($aUpload['blobId'])) {
			throw new \RuntimeException('JMAP upload failed');
		}

		$aRes = $this->call([['Email/import', ['accountId' => $sAccount, 'emails' => ['m' => [
			'blobId' => $aUpload['blobId'],
			'mailboxIds' => [$sSent => true],
			'keywords' => ['$seen' => true],
		]]], 'i']]);
		$sEmailId = $aRes[0][1]['created']['m']['id'] ?? '';
		if (!$sEmailId) {
			throw new \RuntimeException('JMAP import failed: ' . static::describe($aRes[0][1]['notCreated']['m'] ?? $aRes[0]));
		}

		$aRcptTo = [];
		foreach ($aRcpt as $sEmail) {
			$aRcptTo[] = ['email' => $sEmail, 'parameters' => null];
		}
		$aRes = $this->call([['EmailSubmission/set', ['accountId' => $sAccount, 'create' => ['s' => [
			'identityId' => $sIdentity,
			'emailId' => $sEmailId,
			'envelope' => [
				'mailFrom' => ['email' => $sFrom, 'parameters' => ['HOLDUNTIL' => \gmdate('Y-m-d\\TH:i:s\\Z', $iSendAt)]],
				'rcptTo' => $aRcptTo,
			],
		]]], 's']]);
		$aCreated = $aRes[0][1]['created']['s'] ?? null;
		if (!$aCreated) {
			// Do not leave a "sent" copy of a message that will never go out
			$this->call([['Email/set', ['accountId' => $sAccount, 'destroy' => [$sEmailId]], 'd']]);
			throw new \RuntimeException('JMAP submission failed: ' . static::describe($aRes[0][1]['notCreated']['s'] ?? $aRes[0]));
		}
		return ['id' => $aCreated['id'], 'sendAt' => $aCreated['sendAt'] ?? ''];
	}

	/**
	 * The user's pending scheduled messages, soonest first.
	 *
	 * @return array<array{id: string, sendAt: int, subject: string, to: array}>
	 */
	public function Pending() : array
	{
		$sAccount = $this->accountId();
		$aRes = $this->call([
			// Sorted below: Stalwart does not sort submissions by sendAt
			['EmailSubmission/query', ['accountId' => $sAccount,
				'filter' => ['undoStatus' => 'pending']], 'q'],
			['EmailSubmission/get', ['accountId' => $sAccount,
				'#ids' => ['resultOf' => 'q', 'name' => 'EmailSubmission/query', 'path' => '/ids'],
				'properties' => ['emailId', 'sendAt', 'envelope']], 'g'],
			['Email/get', ['accountId' => $sAccount,
				'#ids' => ['resultOf' => 'g', 'name' => 'EmailSubmission/get', 'path' => '/list/*/emailId'],
				'properties' => ['subject', 'to', 'cc', 'bcc']], 'e'],
		]);
		$aEmails = [];
		foreach ($aRes[2][1]['list'] ?? [] as $aEmail) {
			$aEmails[$aEmail['id']] = $aEmail;
		}
		$aResult = [];
		foreach ($aRes[1][1]['list'] ?? [] as $aSub) {
			$aEmail = $aEmails[$aSub['emailId']] ?? [];
			$aTo = [];
			foreach ($aSub['envelope']['rcptTo'] ?? [] as $aR) {
				$aTo[] = $aR['email'];
			}
			$aResult[] = [
				'id' => (string) $aSub['id'],
				'sendAt' => (int) \strtotime($aSub['sendAt'] ?? ''),
				'subject' => (string) ($aEmail['subject'] ?? ''),
				'to' => $aTo,
			];
		}
		\usort($aResult, static fn($a, $b) => $a['sendAt'] <=> $b['sendAt']);
		return $aResult;
	}

	/**
	 * Cancels a pending submission and moves its copy from Sent to Drafts, so it
	 * can be edited and sent again.
	 */
	public function Cancel(string $sSubmissionId) : void
	{
		$sAccount = $this->accountId();
		$aRes = $this->call([['EmailSubmission/get', ['accountId' => $sAccount,
			'ids' => [$sSubmissionId], 'properties' => ['emailId', 'undoStatus']], 'g']]);
		$aSub = $aRes[0][1]['list'][0] ?? null;
		if (!$aSub) {
			throw new \RuntimeException('Scheduled message not found');
		}
		switch ($aSub['undoStatus'] ?? '') {
			case 'pending':
				break;
			case 'canceled':
				throw new \RuntimeException('The message was already cancelled');
			default:
				throw new \RuntimeException('The message has already been sent');
		}

		$aRes = $this->call([['EmailSubmission/set', ['accountId' => $sAccount,
			'update' => [$sSubmissionId => ['undoStatus' => 'canceled']]], 'c']]);
		if (!\array_key_exists($sSubmissionId, $aRes[0][1]['updated'] ?? [])) {
			throw new \RuntimeException('Cancel failed: ' . static::describe($aRes[0][1]['notUpdated'][$sSubmissionId] ?? $aRes[0]));
		}

		// Best effort: the message is already stopped even if this move fails
		try {
			$this->call([['Email/set', ['accountId' => $sAccount, 'update' => [$aSub['emailId'] => [
				'mailboxIds' => [$this->mailboxByRole('drafts') => true],
				'keywords' => ['$draft' => true, '$seen' => true],
			]]], 'm']]);
		} catch (\Throwable $e) {
		}
	}

	private function accountId() : string
	{
		if (null === $this->sAccountId) {
			$aSession = $this->http('GET', '/.well-known/jmap', null, [], 3);
			$sId = $aSession['primaryAccounts']['urn:ietf:params:jmap:submission'] ?? '';
			if (!$sId) {
				throw new \RuntimeException('The mail server offers no JMAP submission for this account');
			}
			$this->sAccountId = $sId;
		}
		return $this->sAccountId;
	}

	private function identityFor(string $sFrom) : string
	{
		$aRes = $this->call([['Identity/get', ['accountId' => $this->accountId()], 'i']]);
		foreach ($aRes[0][1]['list'] ?? [] as $aIdentity) {
			if (0 === \strcasecmp($aIdentity['email'] ?? '', $sFrom)) {
				return $aIdentity['id'];
			}
		}
		throw new \RuntimeException("This account cannot send as {$sFrom}");
	}

	private function mailboxByRole(string $sRole) : string
	{
		if (null === $this->aRoles) {
			$this->aRoles = [];
			$aRes = $this->call([['Mailbox/get', ['accountId' => $this->accountId(), 'properties' => ['role']], 'm']]);
			foreach ($aRes[0][1]['list'] ?? [] as $aBox) {
				if (!empty($aBox['role'])) {
					$this->aRoles[$aBox['role']] = $aBox['id'];
				}
			}
		}
		if (empty($this->aRoles[$sRole])) {
			throw new \RuntimeException("No {$sRole} folder");
		}
		return $this->aRoles[$sRole];
	}

	private function call(array $aCalls) : array
	{
		$aResult = $this->http('POST', '/jmap/', \json_encode(['using' => self::USING, 'methodCalls' => $aCalls]),
			['Content-Type' => 'application/json']);
		$aResponses = $aResult['methodResponses'] ?? null;
		if (!\is_array($aResponses)) {
			throw new \RuntimeException('JMAP: unexpected response');
		}
		foreach ($aResponses as $aResponse) {
			if ('error' === ($aResponse[0] ?? '')) {
				throw new \RuntimeException('JMAP error: ' . static::describe($aResponse[1] ?? []));
			}
		}
		return $aResponses;
	}

	private function http(string $sMethod, string $sPath, ?string $sBody, array $aHeaders, int $iRedirects = 0) : array
	{
		$oHttp = HTTP\Request::factory();
		$oHttp->timeout = 20;
		$oHttp->verify_peer = true;
		$oHttp->max_redirects = $iRedirects;
		$oHttp->max_response_kb = 10240;
		$oHttp->setAuth(HTTP\Request::AUTH_BASIC, $this->sUser, $this->sPass);
		$oResponse = $oHttp->doRequest($sMethod, $this->sBase . $sPath, $sBody, $aHeaders + ['Accept' => 'application/json']);
		if (!$oResponse) {
			throw new \RuntimeException('JMAP: no response from the mail server');
		}
		if ($oResponse->status < 200 || $oResponse->status >= 300) {
			throw new \RuntimeException("JMAP: HTTP {$oResponse->status}");
		}
		$aResult = \json_decode($oResponse->body, true);
		if (!\is_array($aResult)) {
			throw new \RuntimeException('JMAP: invalid JSON');
		}
		return $aResult;
	}

	private static function describe($mError) : string
	{
		if (\is_array($mError)) {
			return \trim(($mError['type'] ?? '') . ' ' . ($mError['description'] ?? ''));
		}
		return (string) $mError;
	}
}
