<?php

// Run with: php test/pisuhand-login.php
// The rules of the pisuhand-login plugin (plugins/pisuhand-login/PisuhandRules.php):
// which pisuhand.ee person may open which mailboxes, and when a session has to go.

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

require __DIR__.'/../plugins/pisuhand-login/PisuhandRules.php';

$map = ['users' => [
	'august' => ['augustroosi@augustroosi.ee', 'Info@vihku.ee', 'info@vihku.ee'],
	'joonatan' => ['joonatan@vihku.ee', 'info@vihku.ee'],
	'empty' => [],
]];
$passwords = [
	'augustroosi@augustroosi.ee' => 'a',
	'info@vihku.ee' => 'i',
	'joonatan@vihku.ee' => 'j',
];

// secretOk
check(PisuhandRules::secretOk('s3cret', 's3cret'), 'equal secret refused');
check(!PisuhandRules::secretOk('s3creT', 's3cret'), 'different secret accepted');
check(!PisuhandRules::secretOk('', ''), 'empty expected secret accepted');
check(!PisuhandRules::secretOk('x', ''), 'any secret accepted when none is configured');

// mailboxesFor: lowercased, deduplicated, order kept
check(PisuhandRules::mailboxesFor('august', $map) === ['augustroosi@augustroosi.ee', 'info@vihku.ee'],
	'august mailboxes wrong: '.json_encode(PisuhandRules::mailboxesFor('august', $map)));
check(PisuhandRules::mailboxesFor('nobody', $map) === [], 'unknown person got mailboxes');
check(PisuhandRules::mailboxesFor('../x', $map) === [], 'bad person id accepted');
check(PisuhandRules::mailboxesFor('August', $map) === [], 'person id is not matched exactly');
check(PisuhandRules::mailboxesFor('august', ['users' => 'x']) === [], 'broken map not handled');

// plan
$p = PisuhandRules::plan(['augustroosi@augustroosi.ee', 'info@vihku.ee'], $passwords);
check($p === ['main' => 'augustroosi@augustroosi.ee', 'extra' => ['info@vihku.ee'], 'missing' => []],
	'plan wrong: '.json_encode($p));
$p = PisuhandRules::plan(['new@vihku.ee', 'info@vihku.ee', 'gone@vihku.ee', 'joonatan@vihku.ee'], $passwords);
check($p['main'] === 'info@vihku.ee', 'main is not the first mailbox with a password');
check($p['extra'] === ['joonatan@vihku.ee'], 'extra wrong: '.json_encode($p['extra']));
check($p['missing'] === ['new@vihku.ee', 'gone@vihku.ee'], 'missing wrong: '.json_encode($p['missing']));
$p = PisuhandRules::plan(['new@vihku.ee'], $passwords);
check($p['main'] === null && $p['extra'] === [], 'no password still gave a main account');

// sessionOk: is a restored session account still what this person may have?
$plan = PisuhandRules::plan(['augustroosi@augustroosi.ee', 'info@vihku.ee'], $passwords);
check(PisuhandRules::sessionOk('augustroosi@augustroosi.ee', true, $plan, ['info@vihku.ee']),
	'august main session refused');
check(PisuhandRules::sessionOk('info@vihku.ee', false, $plan, null), 'august additional account refused');
// another person in the same browser: joonatan's main is not august's
$jplan = PisuhandRules::plan(['joonatan@vihku.ee', 'info@vihku.ee'], $passwords);
check(!PisuhandRules::sessionOk('augustroosi@augustroosi.ee', true, $jplan, ['info@vihku.ee']),
	'joonatan kept august\'s session');
check(!PisuhandRules::sessionOk('augustroosi@augustroosi.ee', false, $jplan, null),
	'joonatan kept august\'s mailbox as an additional account');
// rights changed: every stored account must still be in the plan
check(!PisuhandRules::sessionOk('augustroosi@augustroosi.ee', true, $plan, ['info@vihku.ee', 'joonatan@vihku.ee']),
	'a removed mailbox stays in the account list');
check(PisuhandRules::sessionOk('augustroosi@augustroosi.ee', true, $plan, []),
	'a session missing an extra (failed or newly given) is thrown away, which would loop');
check(PisuhandRules::sessionOk('AugustRoosi@augustroosi.ee', true, $plan, ['INFO@vihku.ee']),
	'case of addresses matters');
// nobody (no mailboxes): nothing allowed
$none = PisuhandRules::plan([], $passwords);
check(!PisuhandRules::sessionOk('info@vihku.ee', true, $none, []), 'person without mailboxes kept a session');

echo "pisuhand-login: OK\n";
