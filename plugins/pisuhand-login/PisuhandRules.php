<?php

/**
 * The rules of the pisuhand-login plugin, without any Tachyon dependency so
 * test/pisuhand-login.php can run them on their own.
 *
 * The map (written by pisuhand's tools/access.py) says which mailboxes each
 * pisuhand.ee person opens: {"users": {"august": ["a@x", "b@y"]}}. The first
 * one with a password is the main account, the rest are additional accounts.
 * Each person's main mailbox is their own (access.py refuses one shared as the
 * main of two people), because Tachyon keeps the additional-account list under
 * the main account.
 */
final class PisuhandRules
{
	public static function secretOk(string $given, string $expected) : bool
	{
		return '' !== $expected && \hash_equals($expected, $given);
	}

	/** @return list<string> */
	public static function mailboxesFor(string $user, array $map) : array
	{
		if (!\preg_match('/^[a-z0-9-]{1,31}$/D', $user)
		 || !isset($map['users']) || !\is_array($map['users'])
		 || !isset($map['users'][$user]) || !\is_array($map['users'][$user])) {
			return [];
		}
		$out = [];
		foreach ($map['users'][$user] as $mailbox) {
			if (\is_string($mailbox) && \str_contains($mailbox, '@')) {
				$out[\strtolower(\trim($mailbox))] = true;
			}
		}
		return \array_keys($out);
	}

	/**
	 * @param list<string> $mailboxes
	 * @param array<string,string> $passwords mailbox => password
	 * @return array{main:?string, extra:list<string>, missing:list<string>}
	 */
	public static function plan(array $mailboxes, array $passwords) : array
	{
		$main = null;
		$extra = [];
		$missing = [];
		foreach ($mailboxes as $mailbox) {
			if (!isset($passwords[$mailbox]) || !\is_string($passwords[$mailbox]) || '' === $passwords[$mailbox]) {
				$missing[] = $mailbox;
			} else if (null === $main) {
				$main = $mailbox;
			} else {
				$extra[] = $mailbox;
			}
		}
		return ['main' => $main, 'extra' => $extra, 'missing' => $missing];
	}

	/**
	 * May a session account restored from its cookie stay?
	 * Main account: it must be this person's main mailbox, and every account in
	 * the stored additional-account list must still be in the plan (so removed
	 * rights end the session at the next request; new ones arrive with the next
	 * login, and an extra that failed to log in does not force a login loop).
	 * Additional account: it must be one of the plan's extra mailboxes.
	 *
	 * @param ?list<string> $storedExtra emails in the stored list (main only)
	 */
	public static function sessionOk(string $email, bool $isMain, array $plan, ?array $storedExtra) : bool
	{
		$email = \strtolower($email);
		if (null === $plan['main']) {
			return false;
		}
		if (!$isMain) {
			return \in_array($email, $plan['extra'], true);
		}
		if ($email !== $plan['main']) {
			return false;
		}
		foreach ($storedExtra ?? [] as $stored) {
			if (!\in_array(\strtolower($stored), $plan['extra'], true)) {
				return false;
			}
		}
		return true;
	}
}
