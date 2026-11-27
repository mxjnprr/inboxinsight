<?php
/* Copyright (C) 2026 Air MKG
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    inboxinsight/ajax/insight.php
 * \ingroup inboxinsight
 * \brief   Summary of the block « Overview » of a mail, as JSON (read by the panel of Inbox, then by js/inboxinsight.js)
 *
 * Read only. Parameters: mail (row of the index of Inbox), socid, contactid, from (given by the hook inboxMailPanels).
 * Nothing is trusted from them: the mailbox of the mail, the thirdparty and each kind of data are checked against
 * the rights of the user. A refusal answers « hidden »: the block goes away without saying why.
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}

// Load Dolibarr environment
$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
	$res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
}
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1)).'/main.inc.php')) {
	$res = @include substr($tmp, 0, ($i + 1)).'/main.inc.php';
}
if (!$res && file_exists('../../main.inc.php')) {
	$res = @include '../../main.inc.php';
}
if (!$res && file_exists('../../../main.inc.php')) {
	$res = @include '../../../main.inc.php';
}
if (!$res) {
	http_response_code(500);
	exit;
}

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

require_once __DIR__.'/../class/inboxinsight.class.php';

top_httphead('application/json');
header('Cache-Control: private, no-store');

$hidden = json_encode(array('hidden' => true));
if (!isModEnabled('inbox') || !isModEnabled('inboxinsight') || empty($user->id) || !empty($user->socid) || !$user->hasRight('inbox', 'webmail', 'use')) {
	echo $hidden;
	exit;
}

$insight = new InboxInsight($db);
$data = $insight->build($user, GETPOSTINT('mail'), GETPOSTINT('socid'), GETPOSTINT('contactid'), (string) GETPOST('from', 'email'));

echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

$db->close();
