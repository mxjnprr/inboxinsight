<?php
/* Copyright (C) 2026 Air MKG
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    inboxinsight/class/actions_inboxinsight.class.php
 * \ingroup inboxinsight
 * \brief   Hook of Inbox: the block of the module in the panel of a mail
 */

/**
 * Hooks of the module InboxInsight
 */
class ActionsInboxInsight
{
	/** @var DoliDB */
	public $db;
	/** @var string */
	public $error = '';
	/** @var string[] */
	public $errors = array();
	/** @var array<string,mixed> */
	public $results = array();
	/** @var string */
	public $resprints = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Block « Overview » in the panel of a mail (hook inboxMailPanels of Inbox, context inbox). Only its title and
	 * the address of its summary are given here: the rights are checked again by the page that computes it.
	 *
	 * @param array<string,mixed> $parameters  mail, account, message_id, from, subject, mailref, socid, contactid
	 * @param object|null         $object      Not used
	 * @param string              $action      Not used
	 * @param HookManager         $hookmanager Hook manager
	 * @return int 0
	 */
	public function inboxMailPanels($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		$mail = (int) ($parameters['mail'] ?? 0);
		if ($mail <= 0 || empty($user->id) || !empty($user->socid)) {
			return 0;
		}
		$langs->load('inboxinsight@inboxinsight');
		$url = dol_buildpath('/inboxinsight/ajax/insight.php', 1).'?mail='.$mail
			.'&socid='.((int) ($parameters['socid'] ?? 0)).'&contactid='.((int) ($parameters['contactid'] ?? 0))
			.'&from='.rawurlencode(substr((string) ($parameters['from'] ?? ''), 0, 255));
		// The results of the modules are merged key by key: the blocks already given by another module are kept
		$panels = is_array($hookmanager->resArray['panels'] ?? null) ? $hookmanager->resArray['panels'] : array();
		$panels[] = array('id' => 'inboxinsight', 'title' => $langs->transnoentities('InboxInsightTitle'), 'icon' => 'contact-card', 'url' => $url);
		$this->results['panels'] = $panels;

		return 0;
	}
}
