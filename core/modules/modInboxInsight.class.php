<?php
/* Copyright (C) 2026 Air MKG
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Module InboxInsight : dans le panneau Dolibarr d'un mail lu dans Inbox (Thersane), un bloc « Vue d'ensemble » sur
 * l'expéditeur : échanges par mail, chiffre d'affaires par année, commandes, devis, factures, impayés, tickets.
 * Branché par le hook « inboxMailPanels » et les module_parts « inboxjs » / « inboxcss » documentés par Inbox
 * (doc/dev/extend-application.md) : aucun fichier d'Inbox n'est modifié, le module survit à ses mises à jour.
 */

include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

class modInboxInsight extends DolibarrModules
{
	public function __construct($db)
	{
		$this->db = $db;

		$this->numero = 500571;
		$this->rights_class = 'inboxinsight';
		$this->family = 'interface';
		$this->module_position = '90';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = "Inbox : vue d'ensemble du tiers dans le panneau d'un mail (échanges, chiffre d'affaires, commandes, factures, impayés, tickets)";
		$this->editor_name = 'Air MKG';
		$this->version = '1.3.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'stats';

		$this->module_parts = array(
			// Hook inboxMailPanels (contexte « inbox ») : le bloc du module dans le panneau d'un mail
			'hooks' => array('inbox'),
			// Fichiers chargés par la page de l'application Inbox, après les siens (Dolibarr.tools.inbox prêt)
			'inboxjs' => array('/inboxinsight/js/inboxinsight.js'),
			'inboxcss' => array('/inboxinsight/css/inboxinsight.css'),
		);

		$this->dirs = array();
		$this->config_page_url = array('setup.php@inboxinsight');
		$this->depends = array('modInbox');
		$this->requiredby = array();
		$this->langfiles = array('inboxinsight@inboxinsight');
		$this->phpmin = array(7, 4);
		$this->need_dolibarr_version = array(23, -3);

		// Aucun droit propre : chaque partie du bloc demande le droit de Dolibarr sur ses données (factures,
		// commandes, devis, tickets...) et l'accès au tiers ; les mails comptés sont ceux des boîtes lisibles.
		$this->const = array();
		$this->rights = array();
		$this->menu = array();
	}

	public function init($options = '')
	{
		return $this->_init(array(), $options);
	}

	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}
}
