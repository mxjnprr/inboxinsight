<?php
/* Copyright (C) 2026 Air MKG
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    inboxinsight/admin/setup.php
 * \ingroup inboxinsight
 * \brief   Settings of the module: one switch per piece of information of the block « Overview »
 *
 * Everything is shown until it is switched off. A switch off is the constant INBOXINSIGHT_HIDE_<key> (list of the
 * keys: InboxInsight::settings()); what is switched off is not computed at all. For every user: these are not rights,
 * the rights of Dolibarr still decide what each user may see among what is left on.
 */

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
	die('Include of main fails');
}

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formsetup.class.php';
dol_include_once('/inboxinsight/class/inboxinsight.class.php');

$langs->loadLangs(array('admin', 'inboxinsight@inboxinsight'));

if (!$user->admin || !isModEnabled('inboxinsight')) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$keys = array();
foreach (InboxInsight::settings() as $group) {
	foreach ($group as $key) {
		$keys[] = 'INBOXINSIGHT_HIDE_'.$key;
	}
}

// Without JavaScript the switches are links: set_<constant> hides, del_<constant> shows again
$reg = array();
if (preg_match('/^(set|del)_(INBOXINSIGHT_HIDE_[A-Z_]+)$/', $action, $reg) && in_array($reg[2], $keys, true)) {
	$ok = $reg[1] === 'set' ? dolibarr_set_const($db, $reg[2], '1', 'chaine', 0, '', $conf->entity) : dolibarr_del_const($db, $reg[2], $conf->entity);
	if ($ok > 0) {
		header('Location: '.$_SERVER['PHP_SELF']);
		exit;
	}
	setEventMessages($db->lasterror(), null, 'errors');
}

// One line per piece of information; the switch is on while its constant « hide » is not set
$formSetup = new FormSetup($db);
foreach (InboxInsight::settings() as $group => $list) {
	$title = $formSetup->newItem('INBOXINSIGHT_GROUP_'.$group)->setAsTitle();
	$title->nameText = $langs->trans('InboxInsightSetGroup'.$group);
	foreach ($list as $key) {
		$item = $formSetup->newItem('INBOXINSIGHT_HIDE_'.$key);
		$item->nameText = $langs->trans('InboxInsightSet'.$key);
		$help = 'InboxInsightSet'.$key.'Help';
		if ($langs->trans($help) !== $help) {
			$item->helpText = $langs->trans($help);
		}
		$item->fieldOverride = ajax_constantonoff('INBOXINSIGHT_HIDE_'.$key, array(), null, 1);
	}
}

$title = $langs->trans('InboxInsightSetup');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-inboxinsight page-admin_setup');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($title, $linkback, 'title_setup');

print '<span class="opacitymedium">'.$langs->trans('InboxInsightSetupIntro').'</span><br><br>';
print $formSetup->generateOutput(false);

llxFooter();
$db->close();
