<?php
/* Copyright (C) 2026 Air MKG
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    inboxinsight/class/inboxinsight.class.php
 * \ingroup inboxinsight
 * \brief   Overview of the sender of a mail: mails exchanged, and for a thirdparty of Dolibarr its revenue by
 *          year, weight and seasonality, orders, deliveries, proposals, invoices, late payments, tickets, agenda,
 *          projects, contracts, products; for a supplier what we buy and what is late; for a prospect its status
 */

/**
 * Everything the block « Overview » shows for a mail. Read only.
 *
 * Rights: the mail must be in a mailbox the user can read (InboxAccess, else nothing at all); the thirdparty must be
 * readable by the user (rights of Dolibarr, salesmen restriction included); each section is computed only with its
 * module enabled and the right of Dolibarr on its data. The mails counted are the ones of the mailboxes the user can
 * read. Amounts are without tax, in the main currency. Every text is formatted here (language of the user); the
 * browser only draws.
 *
 * A section is: id, title, sum (one line read when it is folded), sumLevel, open (unfolded by default), rows, and
 * for some a hero figure, bars (chart, spark) or a list of mails.
 */
class InboxInsight
{
	/** Years of the chart of the revenue (the current one included) */
	const YEARS = 6;
	/** Months without invoice after which a customer is said inactive */
	const INACTIVE_MONTHS = 12;
	/** Products shown, and months they are looked for */
	const TOP_PRODUCTS = 3;
	const TOP_PRODUCTS_MONTHS = 24;
	/** Paid invoices read for the payment delay, and months they are looked for */
	const DELAY_INVOICES = 100;
	const DELAY_MONTHS = 36;
	/** Days after the due date, on average, that make a slow payer */
	const SLOW_PAYER_DAYS = 15;
	/** Last mails listed */
	const LAST_MAILS = 5;
	/** Mails received since our last one that are worth a word on top */
	const UNANSWERED_MAILS = 2;
	/** Orders read for the usual time between two orders */
	const RHYTHM_ORDERS = 12;
	/** Characters of the notes of the thirdparty */
	const NOTE_LENGTH = 320;
	/** Last mails read for our reply time and the last ones listed */
	const REPLY_MAILS = 200;
	/** Days a conversation may wait for our answer before it is said on top */
	const WAIT_DAYS = 3;
	/** Days before the end of validity of an open proposal that are worth a word */
	const PROPAL_EXPIRE_DAYS = 15;
	/** Rank among the customers shown as a tag, up to this one */
	const TOP_RANK = 10;

	/** @var DoliDB */
	protected $db;
	/** @var array<int,array{label:string,level:string}> What must be seen first (late invoices, closed thirdparty...) */
	protected $alerts = array();
	/** @var string[] One line per section for the plain summary (when the script of the module does not run) */
	protected $lines = array();
	/** @var array<int,array<string,mixed>> Key figures on top, by priority */
	protected $kpis = array();
	/** @var array{label:string,text:string}|null Notes written on the card of the thirdparty */
	protected $note = null;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

	/**
	 * What the administrator can switch off on the settings page of the module, by group. Everything is shown until
	 * it is switched off: a switch off is the constant INBOXINSIGHT_HIDE_<key>, so a new piece of information of a
	 * later version shows without activating the module again.
	 *
	 * @return array<string,string[]> Group => keys (label: translation key InboxInsightSet<key>)
	 */
	public static function settings()
	{
		return array(
			'TOP' => array('KPIS', 'NOTES'),
			'SECTIONS' => array('REVENUE', 'SUPPLIER', 'MAILS', 'INVOICES', 'ORDERS', 'PROPOSALS', 'TICKETS', 'AGENDA', 'PROJECTS', 'CONTRACTS', 'INTERVENTIONS', 'PRODUCTS', 'IDENTITY'),
			'DETAILS' => array('REVENUE_WEIGHT', 'REVENUE_SEASON', 'REVENUE_MARGIN', 'MAIL_LAST', 'MAIL_REPLY', 'MAIL_WHO', 'MAIL_BOUNCE', 'PAY_DELAY', 'ORDER_DELIVERY', 'ORDER_RHYTHM', 'PROPAL_EXPIRE', 'PROSPECT'),
		);
	}

	/**
	 * A piece of information is shown unless the administrator switched it off
	 *
	 * @param string $key Key of settings()
	 * @return bool
	 */
	protected function shown($key)
	{
		return !getDolGlobalString('INBOXINSIGHT_HIDE_'.$key);
	}

	/**
	 * Summary of the block for a mail
	 *
	 * @param User   $user      User
	 * @param int    $mailId    Row of the index of Inbox
	 * @param int    $socId     Thirdparty recognized by Inbox, 0 if none
	 * @param int    $contactId Contact recognized by Inbox, 0 if none
	 * @param string $from      Address of the sender given by Inbox
	 * @return array<string,mixed> badges, lines, links (plain summary drawn by Inbox) and insight (drawn by the module); or hidden
	 */
	public function build(User $user, $mailId, $socId, $contactId, $from)
	{
		global $langs;

		$langs->loadLangs(array('inboxinsight@inboxinsight', 'companies', 'bills', 'orders', 'propal', 'commercial'));
		$this->alerts = array();
		$this->lines = array();
		$this->kpis = array();
		$this->note = null;

		$mail = $this->mailRow($user, (int) $mailId);
		if ($mail === null) {
			return array('hidden' => true);
		}
		$ours = $this->ownAddresses();
		$email = $this->counterpart($mail, (string) $from, $ours);
		$soc = (int) $socId > 0 ? $this->thirdparty($user, (int) $socId) : null;
		$s = $soc ? (int) $soc->rowid : 0;

		$tags = array();
		$links = array();
		$sections = array();
		// The mails are computed first (they do not depend on the thirdparty) but shown after the money
		$mails = $this->shown('MAILS') ? $this->mails($user, $mail, $s, $email, $ours) : null;
		if ($soc) {
			$tags = $this->tags($user, $soc, (int) $contactId);
			$links[] = array('label' => $langs->transnoentities('InboxInsightLinkCard'), 'url' => DOL_URL_ROOT.'/societe/card.php?socid='.$s);
			$isCustomer = in_array((int) $soc->client, array(1, 2, 3), true);
			$canInvoice = $this->can($user, 'facture', array(array('facture', 'lire')));
			$revenue = $canInvoice && $this->shown('REVENUE') ? $this->revenue($user, $soc, $isCustomer) : null;
			if ($revenue && $revenue['rank'] > 0 && $revenue['rank'] <= self::TOP_RANK) {
				array_splice($tags, 1, 0, array(array('label' => $langs->transnoentities('InboxInsightTagRank', $revenue['rank']), 'level' => 'info')));
			}
			$sections[] = $revenue ? $revenue['section'] : null;
			if ((int) $soc->fournisseur === 1 && $this->shown('SUPPLIER')) {
				$sections[] = $this->supplier($user, $s);
			}
			$sections[] = $mails;
			if ($canInvoice && $this->shown('INVOICES')) {
				$invoices = $this->invoices($soc);
				$sections[] = $invoices;
				if ($invoices) {
					$links[] = array('label' => $langs->transnoentities('InboxInsightLinkInvoices'), 'url' => DOL_URL_ROOT.'/compta/facture/list.php?socid='.$s);
				}
			}
			if ($this->shown('ORDERS') && $this->can($user, 'commande', array(array('commande', 'lire')))) {
				$orders = $this->orders($user, $s, $isCustomer);
				$sections[] = $orders;
				if ($orders) {
					$links[] = array('label' => $langs->transnoentities('InboxInsightLinkOrders'), 'url' => DOL_URL_ROOT.'/commande/list.php?socid='.$s);
				}
			}
			if ($this->shown('PROPOSALS') && $this->can($user, 'propal', array(array('propal', 'lire')))) {
				$sections[] = $this->proposals($s);
			}
			if ($this->shown('TICKETS') && $this->can($user, 'ticket', array(array('ticket', 'read')))) {
				$sections[] = $this->tickets($s);
			}
			if ($this->shown('AGENDA') && $this->can($user, 'agenda', array(array('agenda', 'allactions', 'read'), array('agenda', 'myactions', 'read')))) {
				$sections[] = $this->agenda($user, $s);
			}
			if ($this->shown('PROJECTS') && $this->can($user, 'project', array(array('projet', 'lire')))) {
				$sections[] = $this->projects($user, $s);
			}
			if ($this->shown('CONTRACTS') && $this->can($user, 'contrat', array(array('contrat', 'lire')))) {
				$sections[] = $this->contracts($s);
			}
			if ($this->shown('INTERVENTIONS') && $this->can($user, 'ficheinter', array(array('ficheinter', 'lire')))) {
				$sections[] = $this->interventions($s);
			}
			if ($canInvoice && $this->shown('PRODUCTS') && $this->can($user, 'product', array(array('produit', 'lire')))) {
				$sections[] = $this->products($s);
			}
			// The notes are read with the card: computed for either of the two, each shown on its own switch
			$identity = $this->shown('IDENTITY') || $this->shown('NOTES') ? $this->identity($user, $soc, (int) $contactId, $revenue) : null;
			$sections[] = $this->shown('IDENTITY') ? $identity : null;
			if (!$this->shown('NOTES')) {
				$this->note = null;
			}
		} else {
			$sections[] = $mails;
			if ((int) $socId <= 0) {
				$tags[] = array('label' => $langs->transnoentities('InboxInsightUnknown'), 'level' => 'neutral');
			}
		}
		$sections = array_values(array_filter($sections));
		if (!$sections && !$tags) {
			return array('hidden' => true);
		}

		// Alerts first, the most serious on top
		$rank = array('danger' => 0, 'warning' => 1, 'info' => 2, 'ok' => 3, 'neutral' => 4);
		usort($this->alerts, function ($a, $b) use ($rank) {
			return $rank[$a['level']] <=> $rank[$b['level']];
		});
		ksort($this->kpis);

		return array(
			// Plain summary, drawn by Inbox alone when the script of the module does not run
			'badges' => array_slice(array_merge($this->alerts, $tags), 0, 6),
			'lines' => array_slice($this->lines, 0, 4),
			'links' => array_slice($links, 0, 3),
			// Full block, drawn by js/inboxinsight.js
			'insight' => array(
				'v' => 2,
				'tags' => $tags,
				'alerts' => $this->alerts,
				'kpis' => $this->shown('KPIS') ? array_slice(array_values($this->kpis), 0, 4) : array(),
				'note' => $this->note,
				'sections' => $sections,
				'labels' => array('fold' => $langs->transnoentities('InboxInsightFold'), 'unfold' => $langs->transnoentities('InboxInsightUnfold'),
					'open' => $langs->transnoentities('InboxInsightOpenMail'), 'received' => $langs->transnoentities('InboxInsightReceived'), 'sent' => $langs->transnoentities('InboxInsightSent'),
					'current' => $langs->transnoentities('InboxInsightCurrentMail')),
			),
		);
	}

	// ---------- Rights ----------

	/**
	 * A module enabled and one of the rights given
	 *
	 * @param User                         $user   User
	 * @param string                       $module Module
	 * @param array<int,array<int,string>> $rights Rights (any of them)
	 * @return bool
	 */
	protected function can(User $user, $module, array $rights)
	{
		if (!isModEnabled($module)) {
			return false;
		}
		foreach ($rights as $r) {
			if (count($r) === 3 ? $user->hasRight($r[0], $r[1], $r[2]) : $user->hasRight($r[0], $r[1])) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Row of the index of a mail the user can read (level read on its mailbox)
	 *
	 * @param User $user   User
	 * @param int  $mailId Row
	 * @return object|null Null: not found, another entity, or a mailbox he cannot read
	 */
	protected function mailRow(User $user, $mailId)
	{
		global $conf;

		if ($mailId <= 0) {
			return null;
		}
		dol_include_once('/inbox/class/inboxaccess.class.php');
		if (!class_exists('InboxAccess')) {
			return null;
		}
		$p = $this->db->prefix();
		$row = $this->db->getRow("SELECT m.rowid, m.fk_account, m.message_id, m.from_email, m.to_text, m.cc_text, m.requester_email FROM ".$p."inbox_mail as m"
			." INNER JOIN ".$p."inbox_account as a ON a.rowid = m.fk_account WHERE m.rowid = ".((int) $mailId)." AND a.entity = ".((int) $conf->entity));
		if (!is_object($row) || !(new InboxAccess($this->db))->check($user, (int) $row->fk_account)) {
			return null;
		}

		return $row;
	}

	/**
	 * The thirdparty, when the user may read it
	 *
	 * @param User $user  User
	 * @param int  $socId Thirdparty
	 * @return object|null
	 */
	protected function thirdparty(User $user, $socId)
	{
		if (!$this->can($user, 'societe', array(array('societe', 'lire')))) {
			return null;
		}
		require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';
		if (!checkUserAccessToObject($user, array('societe'), (int) $socId, '&societe', '', '', 'rowid')) {
			return null;
		}
		$row = $this->db->getRow("SELECT s.rowid, s.nom, s.client, s.fournisseur, s.status, s.datec, s.remise_client, s.outstanding_limit, s.code_client, s.tva_intra,"
			." s.note_private, s.note_public, s.cond_reglement, s.mode_reglement, s.price_level, s.fk_stcomm, s.fk_prospectlevel FROM ".$this->db->prefix()."societe as s"
			." WHERE s.rowid = ".((int) $socId)." AND s.entity IN (".getEntity('societe').")");

		return is_object($row) ? $row : null;
	}

	// ---------- Mails ----------

	/**
	 * Addresses and domains of the mailboxes of Inbox: a mail written from them is one of ours
	 *
	 * @return array{emails:string[],domains:string[]}
	 */
	protected function ownAddresses()
	{
		global $conf;

		$p = $this->db->prefix();
		$emails = array();
		$rows = $this->db->getRows("SELECT a.email FROM ".$p."inbox_account as a WHERE a.entity = ".((int) $conf->entity)
			." UNION SELECT i.email FROM ".$p."inbox_identity as i INNER JOIN ".$p."inbox_account as a2 ON a2.rowid = i.fk_account WHERE a2.entity = ".((int) $conf->entity).$this->db->plimit(2000));
		foreach (is_array($rows) ? $rows : array() as $r) {
			$e = strtolower(trim((string) $r->email));
			if ($e !== '') {
				$emails[$e] = $e;
			}
		}
		// Domains of ours as Inbox knows them (shared domains left out by Inbox itself)
		$domains = array();
		dol_include_once('/inbox/class/inboxcited.class.php');
		if (class_exists('InboxCited') && method_exists('InboxCited', 'ownDomains')) {
			try {
				$found = (new InboxCited($this->db))->ownDomains();
				$domains = is_array($found) ? array_values(array_filter(array_map('strval', $found))) : array();
			} catch (Throwable $e) {
				$domains = array();
			}
		}

		return array('emails' => array_values($emails), 'domains' => $domains);
	}

	/**
	 * @param string                                  $email Address, lower case
	 * @param array{emails:string[],domains:string[]} $ours  Our addresses
	 * @return bool
	 */
	protected function isOurs($email, array $ours)
	{
		$at = strrpos($email, '@');

		return in_array($email, $ours['emails'], true) || ($at !== false && in_array(substr($email, $at + 1), $ours['domains'], true));
	}

	/**
	 * Address of the other side of a mail: its sender (or the requester of a site), its first recipient when we wrote it
	 *
	 * @param object                                  $mail Row of the index
	 * @param string                                  $from Address given by Inbox
	 * @param array{emails:string[],domains:string[]} $ours Our addresses
	 * @return string '' when none
	 */
	protected function counterpart($mail, $from, array $ours)
	{
		foreach (array($from, (string) $mail->requester_email, (string) $mail->from_email) as $candidate) {
			$candidate = strtolower(trim($candidate));
			if ($candidate !== '' && isValidEmail($candidate) && !$this->isOurs($candidate, $ours)) {
				return $candidate;
			}
		}
		$m = array();
		preg_match_all('/[^\s<>,;"\']+@[^\s<>,;"\']+/', (string) $mail->to_text.', '.(string) $mail->cc_text, $m);
		foreach (array_unique(array_map('strtolower', $m[0])) as $candidate) {
			if (isValidEmail($candidate) && !$this->isOurs($candidate, $ours)) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * Mails exchanged with the thirdparty or the address, in the mailboxes the user can read: the previous one
	 * received, the previous one sent, how many, since when, what is waiting for an answer, the last ones, the
	 * months, who writes and which mailboxes are concerned. Junk, trash and drafts apart; a mail filed in two
	 * folders counts once.
	 *
	 * @param User                                    $user  User
	 * @param object                                  $mail  Mail opened
	 * @param int                                     $socId Thirdparty, 0 if none
	 * @param string                                  $email Address of the other side, '' if none
	 * @param array{emails:string[],domains:string[]} $ours  Our addresses
	 * @return array<string,mixed>|null
	 */
	protected function mails(User $user, $mail, $socId, $email, array $ours)
	{
		global $conf, $langs;

		$accounts = array_map('intval', array_keys((new InboxAccess($this->db))->getLevels($user)));
		if (!$accounts || (!$socId && $email === '')) {
			return null;
		}
		$p = $this->db->prefix();
		$e = $this->db->escape($email);
		// Rows by their indexes, one lookup each (an OR would read the whole index)
		$found = array();
		if ($socId) {
			$found[] = "SELECT rowid as id FROM ".$p."inbox_mail WHERE fk_soc = ".((int) $socId);
		}
		if ($email !== '') {
			$found[] = "SELECT rowid as id FROM ".$p."inbox_mail WHERE from_email = '".$e."'";
			$found[] = "SELECT fk_mail as id FROM ".$p."inbox_mail_address WHERE email = '".$e."' AND type IN ('to', 'cc')";
		}
		// Written by us: in a Sent folder, or from one of our addresses or domains
		$out = array("f.role = 'sent'");
		if ($ours['emails']) {
			$out[] = "m.from_email IN ('".implode("', '", array_map(array($this->db, 'escape'), $ours['emails']))."')";
		}
		foreach ($ours['domains'] as $d) {
			$out[] = "m.from_email LIKE '%@".$this->db->escape($this->db->escapeforlike($d))."'";
		}
		// A row without folder gives NULL on the role: said « not ours » rather than unknown
		$isOut = "COALESCE(".implode(' OR ', $out).", 0) = 1";
		$date = "COALESCE(m.date_mail, m.date_received)";
		$key = "COALESCE(NULLIF(m.message_id, ''), CONCAT('#', m.rowid))";
		$cur = (string) $mail->message_id;
		$other = $cur !== '' ? "(m.message_id IS NULL OR m.message_id <> '".$this->db->escape($cur)."')" : "m.rowid <> ".((int) $mail->rowid);
		$base = " INNER JOIN (".implode(' UNION ', $found).") as x ON x.id = m.rowid"
			." LEFT JOIN ".$p."inbox_folder as f ON f.rowid = m.fk_folder";
		$where = " WHERE m.fk_account IN (".implode(', ', $accounts).") AND m.draft = 0 AND (f.role IS NULL OR f.role NOT IN ('junk', 'trash', 'drafts'))";
		$from = " FROM ".$p."inbox_mail as m".$base.$where;
		$row = $this->db->getRow("SELECT COUNT(DISTINCT CASE WHEN ".$isOut." THEN NULL ELSE ".$key." END) as n_in,"
			." COUNT(DISTINCT CASE WHEN ".$isOut." THEN ".$key." ELSE NULL END) as n_out,"
			." MAX(CASE WHEN NOT (".$isOut.") AND ".$other." THEN ".$date." ELSE NULL END) as last_in,"
			." MAX(CASE WHEN ".$isOut." AND ".$other." THEN ".$date." ELSE NULL END) as last_out,"
			." MAX(CASE WHEN ".$isOut." THEN ".$date." ELSE NULL END) as last_out_any,"
			." MIN(".$date.") as first_any".$from);
		if (!is_object($row)) {
			return null;
		}
		$nIn = (int) $row->n_in;
		$nOut = (int) $row->n_out;
		$lastIn = $row->last_in ? $this->db->jdate($row->last_in) : 0;
		$lastOut = $row->last_out ? $this->db->jdate($row->last_out) : 0;
		$first = $row->first_any ? $this->db->jdate($row->first_any) : 0;
		$none = $langs->transnoentities('InboxInsightNone');

		// The last mails, newest first (the same mail in two folders read once): the ones listed, our reply time
		$last = array();
		$seen = array();
		$timeline = array();
		$recent = $this->db->getRows("SELECT m.rowid, m.fk_folder, m.message_id, m.subject, m.thread_key, m.from_name, m.from_email, ".$date." as d, CASE WHEN ".$isOut." THEN 1 ELSE 0 END as is_out".$from
			." ORDER BY d DESC, m.rowid DESC".$this->db->plimit(self::REPLY_MAILS));
		foreach (is_array($recent) ? $recent : array() as $r) {
			$k = (string) $r->message_id !== '' ? (string) $r->message_id : '#'.$r->rowid;
			if (isset($seen[$k])) {
				continue;
			}
			$seen[$k] = 1;
			$isCurrent = $cur !== '' ? (string) $r->message_id === $cur : (int) $r->rowid === (int) $mail->rowid;
			$name = trim(dol_string_nohtmltag((string) $r->from_name, 1));
			$timeline[] = array('ts' => $r->d ? $this->db->jdate($r->d) : 0, 'out' => (int) $r->is_out === 1, 'thread' => (string) $r->thread_key !== '' ? (string) $r->thread_key : $k, 'current' => $isCurrent,
				'msgid' => (string) $r->message_id, 'name' => $name !== '' ? $name : (string) $r->from_email);
			if (count($last) < self::LAST_MAILS) {
				$subject = trim(dol_string_nohtmltag((string) $r->subject, 1));
				$last[] = array('id' => (int) $r->rowid, 'folder' => (int) $r->fk_folder, 'out' => (int) $r->is_out === 1, 'date' => $r->d ? dol_print_date($this->db->jdate($r->d), '%d/%m/%y') : '',
					'subject' => dol_trunc($subject !== '' ? $subject : $langs->transnoentities('InboxInsightNoSubject'), 90), 'current' => $isCurrent);
			}
		}
		// Who wrote our previous mail: the user of Dolibarr when Inbox sent it, else the name it was sent under
		$answerer = '';
		foreach ($this->shown('MAIL_WHO') ? $timeline : array() as $m) {
			if ($m['out'] && !$m['current']) {
				$answerer = $m['name'];
				if ($m['msgid'] !== '') {
					$sender = $this->db->getRow("SELECT u.firstname, u.lastname, u.login FROM ".$p."inbox_outbox as o INNER JOIN ".$p."user as u ON u.rowid = o.fk_user"
						." WHERE o.entity = ".((int) $conf->entity)." AND o.message_id = '".$this->db->escape($m['msgid'])."'");
					if (is_object($sender)) {
						$answerer = trim($sender->firstname.' '.$sender->lastname) ?: (string) $sender->login;
					}
				}
				break;
			}
		}

		$rows = array();
		if ($lastIn) {
			$rows[] = $this->row($langs->transnoentities('InboxInsightMailPrevIn'), dol_print_date($lastIn, 'day'), $this->ago($lastIn));
		} else {
			$firstMail = $nIn <= 1 && !$lastOut;
			$rows[] = $this->row($langs->transnoentities('InboxInsightMailPrevIn'), $none, $firstMail ? $langs->transnoentities('InboxInsightMailFirst') : '');
			if ($firstMail) {
				$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightMailFirstShort'), 'level' => 'info');
			}
		}
		$rows[] = $lastOut ? $this->row($langs->transnoentities('InboxInsightMailPrevOut'), dol_print_date($lastOut, 'day'),
				$this->ago($lastOut).($answerer !== '' ? ' · '.$langs->transnoentities('InboxInsightAnsweredBy', dol_trunc($answerer, 40)) : ''))
			: $this->row($langs->transnoentities('InboxInsightMailPrevOut'), $none);
		$rows[] = $this->row($langs->transnoentities('InboxInsightMailCount'), $langs->transnoentities('InboxInsightMailCountValue', $nIn, $nOut),
			$first ? $langs->transnoentities('InboxInsightSince', dol_print_date($first, '%m/%Y')) : '');

		$replies = $this->shown('MAIL_REPLY') ? $this->replyRows($timeline) : array('rows' => array(), 'waiting' => false);
		foreach ($replies['rows'] as $extra) {
			$rows[] = $extra;
		}
		// Who of us deals with them: the users their mails are assigned to in Inbox
		$assigned = !$this->shown('MAIL_WHO') ? array() : $this->db->getRows("SELECT u.rowid, u.firstname, u.lastname, u.login, COUNT(DISTINCT r.rowid) as n FROM ".$p."inbox_mail as m".$base
			." INNER JOIN ".$p."inbox_mailref as r ON r.entity = ".((int) $conf->entity)." AND r.message_id = m.message_id"
			." INNER JOIN ".$p."inbox_mail_assign as ma ON ma.fk_mailref = r.rowid INNER JOIN ".$p."user as u ON u.rowid = ma.fk_user".$where
			." GROUP BY u.rowid, u.firstname, u.lastname, u.login ORDER BY n DESC".$this->db->plimit(3));
		if (is_array($assigned) && $assigned) {
			$rows[] = $this->row($langs->transnoentities('InboxInsightMailAssigned'), '', implode(' · ', array_map(function ($r) {
				return dol_trunc(trim($r->firstname.' '.$r->lastname) ?: (string) $r->login, 28).' ('.((int) $r->n).')';
			}, $assigned)));
		}

		// Waiting for us: what they wrote since our last mail
		if ($row->last_out_any && $nIn) {
			$wait = $this->db->getRow("SELECT COUNT(DISTINCT ".$key.") as n".$from." AND NOT (".$isOut.") AND ".$date." > '".$this->db->escape((string) $row->last_out_any)."'");
			$pending = is_object($wait) ? (int) $wait->n : 0;
			if ($pending >= self::UNANSWERED_MAILS) {
				$rows[] = $this->row($langs->transnoentities('InboxInsightMailPending'), $langs->transnoentities('InboxInsightMailPendingValue', $pending), '', 'warning');
				$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightAlertPending', $pending), 'level' => 'warning');
			}
		} elseif (!$row->last_out_any && $nIn >= self::UNANSWERED_MAILS && !$replies['waiting']) {
			$rows[] = $this->row($langs->transnoentities('InboxInsightMailPending'), $langs->transnoentities('InboxInsightMailNeverAnswered'), '', 'info');
		}

		// Who writes on their side, which mailboxes of ours are concerned
		if ($socId && $this->shown('MAIL_WHO')) {
			$people = $this->db->getRows("SELECT m.from_email, MAX(m.from_name) as name, COUNT(DISTINCT ".$key.") as n".$from." AND NOT (".$isOut.")"
				." GROUP BY m.from_email ORDER BY n DESC".$this->db->plimit(4));
			if (is_array($people) && count($people) > 1) {
				$rows[] = $this->row($langs->transnoentities('InboxInsightMailPeople'), '', implode(' · ', array_map(function ($r) {
					$name = trim(dol_string_nohtmltag((string) $r->name, 1));

					return dol_trunc($name !== '' ? $name : (string) $r->from_email, 28).' ('.((int) $r->n).')';
				}, $people)));
			}
		}
		$boxes = !$this->shown('MAIL_WHO') ? array() : $this->db->getRows("SELECT a.rowid, a.label, a.email, COUNT(DISTINCT ".$key.") as n FROM ".$p."inbox_mail as m".$base
			." INNER JOIN ".$p."inbox_account as a ON a.rowid = m.fk_account".$where." GROUP BY a.rowid, a.label, a.email ORDER BY n DESC".$this->db->plimit(4));
		if (is_array($boxes) && count($boxes) > 1) {
			$rows[] = $this->row($langs->transnoentities('InboxInsightMailBoxes'), '', implode(' · ', array_map(function ($r) {
				return dol_trunc((string) ($r->label !== null && $r->label !== '' ? $r->label : $r->email), 24).' ('.((int) $r->n).')';
			}, $boxes)));
		}

		// A mail of ours that could not be delivered to this address
		if ($email !== '' && $this->shown('MAIL_BOUNCE')) {
			$bounce = $this->db->getRow("SELECT COUNT(*) as n, MAX(b.date_report) as last_date FROM ".$p."inbox_bounce as b WHERE b.entity = ".((int) $conf->entity)
				." AND b.recipient = '".$e."' AND b.action = 'failed' AND b.fk_account IN (".implode(', ', $accounts).")");
			if (is_object($bounce) && (int) $bounce->n) {
				$when = $bounce->last_date ? dol_print_date($this->db->jdate($bounce->last_date), 'day') : '';
				$rows[] = $this->row($langs->transnoentities('InboxInsightMailBounce'), (string) (int) $bounce->n, $when !== '' ? $langs->transnoentities('InboxInsightMailBounceLast', $when) : '', 'danger');
				$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightAlertBounce'), 'level' => 'danger');
			}
		}

		// The twelve last months
		$now = dol_now();
		$start = dol_time_plus_duree(dol_mktime(0, 0, 0, (int) dol_print_date($now, '%m'), 1, (int) dol_print_date($now, '%Y')), -11, 'm');
		$byMonth = array();
		$months = $this->db->getRows("SELECT date_format(".$date.", '%Y-%m') as ym, COUNT(DISTINCT CASE WHEN ".$isOut." THEN NULL ELSE ".$key." END) as n_in,"
			." COUNT(DISTINCT CASE WHEN ".$isOut." THEN ".$key." ELSE NULL END) as n_out".$from." AND ".$date." >= '".$this->db->idate($start)."'"
			." GROUP BY date_format(".$date.", '%Y-%m')".$this->db->plimit(13));
		foreach (is_array($months) ? $months : array() as $r) {
			$byMonth[(string) $r->ym] = array((int) $r->n_in, (int) $r->n_out);
		}
		$bars = array();
		$total = 0;
		for ($i = 0; $i < 12; $i++) {
			$ts = dol_time_plus_duree($start, $i, 'm');
			$v = $byMonth[dol_print_date($ts, '%Y-%m')] ?? array(0, 0);
			$total += $v[0] + $v[1];
			$bars[] = array('x' => dol_print_date($ts, '%b %Y'), 'v' => $v[0] + $v[1], 'text' => dol_print_date($ts, '%B %Y').' : '.$langs->transnoentities('InboxInsightMailCountValue', $v[0], $v[1]));
		}

		$sum = $langs->transnoentities('InboxInsightSumMails', $nIn, $nOut);
		$this->lines[] = $langs->transnoentities('InboxInsightLineMails', $nIn, $nOut, $lastIn ? $this->ago($lastIn) : $none);
		$this->kpis[40] = $lastIn ? array('label' => $langs->transnoentities('InboxInsightKpiPrevMail'), 'value' => $this->ago($lastIn), 'note' => $langs->transnoentities('InboxInsightSumMails', $nIn, $nOut), 'level' => '')
			: array('label' => $langs->transnoentities('InboxInsightKpiMails'), 'value' => (string) ($nIn + $nOut), 'note' => $langs->transnoentities('InboxInsightSumMails', $nIn, $nOut), 'level' => '');

		return $this->section('mails', $langs->transnoentities($socId ? 'InboxInsightSecMailsSoc' : 'InboxInsightSecMails'), $sum, $rows, array(
			'note' => $socId ? '' : $email, 'open' => true, 'mails' => $this->shown('MAIL_LAST') ? $last : array(), 'mailsLabel' => $langs->transnoentities('InboxInsightMailLast'),
			'spark' => $total >= 3 ? array('label' => $langs->transnoentities('InboxInsightMailMonths'), 'value' => (string) $total, 'bars' => $bars) : null,
		));
	}

	/**
	 * Our reply time and what is waiting, from the last mails: in each conversation, the time from the first mail
	 * not answered yet to our next one. The median, so that one forgotten mail does not hide the habit.
	 *
	 * @param array<int,array<string,mixed>> $timeline Last mails, newest first (ts, out, thread, current)
	 * @return array{rows:array<int,array<string,mixed>>,waiting:bool} Lines, and whether the conversation opened is waiting
	 */
	protected function replyRows(array $timeline)
	{
		global $langs;

		$rows = array();
		$delays = array();
		$waiting = array();
		$current = null;
		$isWaiting = false;
		foreach (array_reverse($timeline) as $m) {
			if (!$m['ts']) {
				continue;
			}
			if ($m['out']) {
				if (isset($waiting[$m['thread']])) {
					$delays[] = max(0, $m['ts'] - $waiting[$m['thread']]);
					unset($waiting[$m['thread']]);
				}
			} elseif (!isset($waiting[$m['thread']])) {
				$waiting[$m['thread']] = $m['ts'];
			}
			if ($m['current']) {
				$current = $m;
			}
		}
		// The conversation of the mail opened: received, and nothing sent since
		if ($current && !$current['out'] && isset($waiting[$current['thread']]) && $waiting[$current['thread']] <= $current['ts']) {
			$since = $waiting[$current['thread']];
			$isWaiting = true;
			$long = dol_now() - $since >= self::WAIT_DAYS * 86400;
			$rows[] = $this->row($langs->transnoentities('InboxInsightMailWaiting'), $this->duration(dol_now() - $since), dol_print_date($since, 'dayhour'), $long ? 'warning' : '');
			if ($long) {
				$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightAlertWaiting', $this->duration(dol_now() - $since)), 'level' => 'warning');
			}
		}
		if (count($delays) >= 2) {
			sort($delays);
			$n = count($delays);
			$median = $n % 2 ? $delays[($n - 1) / 2] : ($delays[$n / 2 - 1] + $delays[$n / 2]) / 2;
			$rows[] = $this->row($langs->transnoentities('InboxInsightReplyTime'), $this->duration($median), $langs->transnoentities('InboxInsightReplyTimeNote', $n));
		}

		return array('rows' => $rows, 'waiting' => $isWaiting);
	}

	/**
	 * A length of time: minutes, hours, then days
	 *
	 * @param int|float $seconds Seconds
	 * @return string
	 */
	protected function duration($seconds)
	{
		global $langs;

		if ($seconds < 3600) {
			return $langs->transnoentities('InboxInsightDurMin', max(1, (int) round($seconds / 60)));
		}
		if ($seconds < 2 * 86400) {
			return $langs->transnoentities('InboxInsightDurHours', (int) round($seconds / 3600));
		}

		return $langs->transnoentities('InboxInsightDays', (int) round($seconds / 86400));
	}

	/**
	 * Prospecting status and potential of a prospect, as the core translates them (label of the dictionary otherwise)
	 *
	 * @param object $soc Thirdparty
	 * @return array{status:string,level:string} '' when not a prospect or not set
	 */
	protected function prospect($soc)
	{
		global $langs;

		$out = array('status' => '', 'level' => '');
		if (!$this->shown('PROSPECT') || !in_array((int) $soc->client, array(2, 3), true)) {
			return $out;
		}
		$p = $this->db->prefix();
		if ($soc->fk_stcomm !== null && $soc->fk_stcomm !== '') {
			$k = 'StatusProspect'.((int) $soc->fk_stcomm);
			$out['status'] = $langs->transnoentities($k);
			if ($out['status'] === $k) {
				$r = $this->db->getRow("SELECT libelle FROM ".$p."c_stcomm WHERE id = ".((int) $soc->fk_stcomm));
				$out['status'] = is_object($r) ? (string) $r->libelle : '';
			}
		}
		$code = trim((string) $soc->fk_prospectlevel);
		if ($code !== '' && $code !== 'PL_NONE') {
			$out['level'] = $langs->transnoentities($code);
			if ($out['level'] === $code) {
				$r = $this->db->getRow("SELECT label FROM ".$p."c_prospectlevel WHERE code = '".$this->db->escape($code)."'");
				$out['level'] = is_object($r) ? (string) $r->label : '';
			}
		}

		return $out;
	}

	// ---------- Thirdparty ----------

	/**
	 * What kind of thirdparty: customer, prospect, supplier, closed, its categories
	 *
	 * @param User   $user      User
	 * @param object $soc       Thirdparty
	 * @param int    $contactId Contact of the mail, 0 if none
	 * @return array<int,array{label:string,level:string}>
	 */
	protected function tags(User $user, $soc, $contactId)
	{
		global $langs;

		$p = $this->db->prefix();
		$tags = array();
		$client = (int) $soc->client;
		if ($client === 1 || $client === 3) {
			$tags[] = array('label' => $langs->transnoentities('Customer'), 'level' => 'info');
		}
		if ($client === 2 || $client === 3) {
			$tags[] = array('label' => $langs->transnoentities('Prospect'), 'level' => 'neutral');
			$prospect = $this->prospect($soc);
			if ($prospect['level'] !== '') {
				$tags[] = array('label' => $langs->transnoentities('InboxInsightTagPotential', dol_strtolower($prospect['level'])), 'level' => 'neutral');
			}
		}
		if ((int) $soc->fournisseur === 1) {
			$tags[] = array('label' => $langs->transnoentities('Supplier'), 'level' => 'neutral');
		}
		if ((int) $soc->status === 0) {
			$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightClosed'), 'level' => 'danger');
		}
		if ($this->can($user, 'categorie', array(array('categorie', 'lire')))) {
			$rows = $this->db->getRows("SELECT DISTINCT c.label FROM ".$p."categorie_societe as cs INNER JOIN ".$p."categorie as c ON c.rowid = cs.fk_categorie"
				." WHERE cs.fk_soc = ".((int) $soc->rowid)." AND c.entity IN (".getEntity('category').") ORDER BY c.label ASC".$this->db->plimit(3));
			foreach (is_array($rows) ? $rows : array() as $r) {
				$tags[] = array('label' => dol_trunc((string) $r->label, 28), 'level' => 'neutral');
			}
		}
		// The contact asked not to receive the mailings
		if ($contactId > 0 && $user->hasRight('societe', 'contact', 'lire')) {
			$c = $this->db->getRow("SELECT c.no_email FROM ".$p."socpeople as c WHERE c.rowid = ".((int) $contactId)." AND c.fk_soc = ".((int) $soc->rowid));
			if (is_object($c) && (int) $c->no_email === 1) {
				$tags[] = array('label' => $langs->transnoentities('InboxInsightNoEmailing'), 'level' => 'neutral');
			}
		}

		return $tags;
	}

	/**
	 * Who they are for us: customer since, code, salesmen, job of the contact, contacts, terms, discount, notes
	 *
	 * @param User                     $user      User
	 * @param object                   $soc       Thirdparty
	 * @param int                      $contactId Contact of the mail, 0 if none
	 * @param array<string,mixed>|null $revenue   Result of revenue(), null without the right on the invoices
	 * @return array<string,mixed>|null
	 */
	protected function identity(User $user, $soc, $contactId, $revenue)
	{
		global $langs;

		$p = $this->db->prefix();
		$s = (int) $soc->rowid;
		$rows = array();
		$sum = array();
		if ($revenue && $revenue['first']) {
			$rows[] = $this->row($langs->transnoentities('InboxInsightCustomerSince'), dol_print_date($revenue['first'], '%m/%Y'), $this->ago($revenue['first']));
			$sum[] = $langs->transnoentities('InboxInsightSumSince', dol_print_date($revenue['first'], '%Y'));
		} elseif ($soc->datec) {
			$created = $this->db->jdate($soc->datec);
			$rows[] = $this->row($langs->transnoentities('InboxInsightCreated'), dol_print_date($created, 'day'), $this->ago($created));
			$sum[] = $langs->transnoentities('InboxInsightSumCreated', dol_print_date($created, '%m/%Y'));
		}
		$prospect = $this->prospect($soc);
		if ($prospect['status'] !== '') {
			$rows[] = $this->row($langs->transnoentities('InboxInsightProspectStatus'), $prospect['status']);
			$sum[] = $prospect['status'];
		}
		if ($prospect['level'] !== '') {
			$rows[] = $this->row($langs->transnoentities('InboxInsightProspectLevel'), $prospect['level']);
		}
		if (trim((string) $soc->code_client) !== '') {
			$rows[] = $this->row($langs->transnoentities('InboxInsightCustomerCode'), (string) $soc->code_client);
		}
		$reps = $this->db->getRows("SELECT u.firstname, u.lastname, u.login FROM ".$p."societe_commerciaux as sc INNER JOIN ".$p."user as u ON u.rowid = sc.fk_user"
			." WHERE sc.fk_soc = ".$s." ORDER BY u.lastname ASC, u.firstname ASC".$this->db->plimit(4));
		$names = array();
		foreach (is_array($reps) ? $reps : array() as $r) {
			$names[] = trim($r->firstname.' '.$r->lastname) ?: (string) $r->login;
		}
		if ($names) {
			$rows[] = $this->row($langs->transnoentities('InboxInsightSalesRep'), implode(', ', $names));
			$sum[] = $langs->transnoentities('InboxInsightSumRep', $names[0]);
		}
		if ($user->hasRight('societe', 'contact', 'lire')) {
			if ($contactId > 0) {
				$c = $this->db->getRow("SELECT c.poste FROM ".$p."socpeople as c WHERE c.rowid = ".((int) $contactId)." AND c.fk_soc = ".$s." AND c.entity IN (".getEntity('contact').")");
				if (is_object($c) && trim((string) $c->poste) !== '') {
					$rows[] = $this->row($langs->transnoentities('InboxInsightContactJob'), dol_trunc(trim((string) $c->poste), 60));
				}
			}
			$n = $this->db->getRow("SELECT COUNT(*) as n FROM ".$p."socpeople as c WHERE c.fk_soc = ".$s." AND c.statut = 1 AND c.entity IN (".getEntity('contact').")");
			if (is_object($n) && (int) $n->n > 1) {
				$rows[] = $this->row($langs->transnoentities('InboxInsightContacts'), (string) (int) $n->n, '', '', DOL_URL_ROOT.'/societe/contact.php?socid='.$s);
			}
		}
		// Payment terms and mode, as their codes are translated by the core (label of the dictionary otherwise)
		if ((int) $soc->cond_reglement > 0) {
			$t = $this->db->getRow("SELECT code, libelle FROM ".$p."c_payment_term WHERE rowid = ".((int) $soc->cond_reglement));
			if (is_object($t)) {
				$k = 'PaymentConditionShort'.strtoupper((string) $t->code);
				$rows[] = $this->row($langs->transnoentities('InboxInsightPayTerms'), $langs->transnoentities($k) !== $k ? $langs->transnoentities($k) : (string) $t->libelle);
			}
		}
		if ((int) $soc->mode_reglement > 0) {
			$t = $this->db->getRow("SELECT code, libelle FROM ".$p."c_paiement WHERE id = ".((int) $soc->mode_reglement));
			if (is_object($t)) {
				$k = 'PaymentTypeShort'.strtoupper((string) $t->code);
				$rows[] = $this->row($langs->transnoentities('InboxInsightPayMode'), $langs->transnoentities($k) !== $k ? $langs->transnoentities($k) : (string) $t->libelle);
			}
		}
		if ((float) $soc->remise_client > 0) {
			$rows[] = $this->row($langs->transnoentities('InboxInsightDiscount'), $this->number($soc->remise_client).' %');
		}
		if ((int) $soc->price_level > 0 && (getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES'))) {
			$rows[] = $this->row($langs->transnoentities('InboxInsightPriceLevel'), (string) (int) $soc->price_level);
		}
		if (trim((string) $soc->tva_intra) !== '') {
			$rows[] = $this->row($langs->transnoentities('InboxInsightVat'), (string) $soc->tva_intra);
		}
		// What was written about them: the private note first
		$text = '';
		foreach (array($soc->note_private, $soc->note_public) as $note) {
			$note = trim((string) preg_replace('/\s+/u', ' ', dol_string_nohtmltag((string) $note, 1)));
			if ($note !== '') {
				$text .= ($text !== '' ? ' · ' : '').$note;
			}
		}
		// Read before anything else: shown on top of the block, not inside this section
		$this->note = $text !== '' ? array('label' => $langs->transnoentities('InboxInsightNotes'), 'text' => dol_trunc($text, self::NOTE_LENGTH)) : null;

		return $rows ? $this->section('identity', $langs->transnoentities('InboxInsightSecIdentity'), implode(' · ', $sum), $rows, array('url' => DOL_URL_ROOT.'/societe/card.php?socid='.$s)) : null;
	}

	/**
	 * Invoices that make the revenue: validated or paid, credit notes subtracted; drafts, replaced and abandoned
	 * invoices apart; deposits apart when Dolibarr counts them as payments (as the statistics of the core)
	 *
	 * @param string $alias Alias of the table of the invoices
	 * @param int    $socId Thirdparty, 0 for all of them
	 * @return string       SQL after WHERE
	 */
	protected function revenueWhere($alias, $socId)
	{
		$types = getDolGlobalString('FACTURE_DEPOSITS_ARE_JUST_PAYMENTS') ? '0, 1, 2, 5' : '0, 1, 2, 3, 5';

		return ((int) $socId > 0 ? $alias.".fk_soc = ".((int) $socId)." AND " : '').$alias.".entity IN (".getEntity('invoice').") AND ".$alias.".fk_statut IN (1, 2) AND ".$alias.".type IN (".$types.")";
	}

	/**
	 * Revenue without tax: current year and its change against the same period of the last one, the years as bars,
	 * the last twelve months as small bars, the total, the margin, the credit notes
	 *
	 * @param User   $user       User
	 * @param object $soc        Thirdparty
	 * @param bool   $isCustomer Customer or prospect: the section shows even without any invoice
	 * @return array{first:int,last:int,rank:int,section:array<string,mixed>|null}
	 */
	protected function revenue(User $user, $soc, $isCustomer)
	{
		global $langs;

		$p = $this->db->prefix();
		$s = (int) $soc->rowid;
		$where = $this->revenueWhere('f', $s);
		$now = dol_now();
		$year = (int) dol_print_date($now, '%Y');
		$month = (int) dol_print_date($now, '%m');
		$title = $langs->transnoentities('InboxInsightSecRevenue');

		$tot = $this->db->getRow("SELECT COUNT(*) as n, SUM(f.total_ht) as ht, MIN(f.datef) as first_date, MAX(f.datef) as last_date FROM ".$p."facture as f WHERE ".$where);
		$n = is_object($tot) ? (int) $tot->n : 0;
		$first = $n && $tot->first_date ? $this->db->jdate($tot->first_date) : 0;
		$last = $n && $tot->last_date ? $this->db->jdate($tot->last_date) : 0;
		if (!$n) {
			// Said plainly for a customer: an empty history is an information too
			return array('first' => 0, 'last' => 0, 'rank' => 0, 'section' => $isCustomer ? $this->section('revenue', $title, $langs->transnoentities('InboxInsightNoInvoice'),
				array($this->row($langs->transnoentities('InboxInsightRevenueTotal'), $langs->transnoentities('InboxInsightNoInvoice'))), array('open' => true)) : null);
		}
		$total = (float) $tot->ht;

		// By year
		$byYear = array();
		$rows = $this->db->getRows("SELECT date_format(f.datef, '%Y') as y, SUM(f.total_ht) as ht, COUNT(*) as n FROM ".$p."facture as f WHERE ".$where
			." AND f.datef >= '".$this->db->idate(dol_mktime(0, 0, 0, 1, 1, $year - self::YEARS + 1))."' GROUP BY date_format(f.datef, '%Y')".$this->db->plimit(self::YEARS + 1));
		foreach (is_array($rows) ? $rows : array() as $r) {
			$byYear[(int) $r->y] = array((float) $r->ht, (int) $r->n);
		}
		// The years before the first invoice are not drawn (two bars at least)
		$start = max($year - self::YEARS + 1, min((int) dol_print_date($first, '%Y'), $year - 1));
		$bars = array();
		$history = array();
		for ($y = $start; $y <= $year; $y++) {
			$v = $byYear[$y][0] ?? 0.0;
			$nb = $byYear[$y][1] ?? 0;
			$bars[] = array('x' => (string) $y, 'v' => round($v, 2), 'short' => $this->compact($v), 'partial' => $y === $year,
				'text' => $langs->transnoentities($y === $year ? 'InboxInsightBarYearPartial' : 'InboxInsightBarYear', $y, $this->money($v), $this->plural($nb, 'InboxInsightNInvoice')));
			// The same years as figures, the newest first: read without the chart, and by a screen reader
			array_unshift($history, $this->row($y === $year ? $langs->transnoentities('InboxInsightRevenueYtd', $y) : (string) $y, $this->money($v), $nb ? $this->plural($nb, 'InboxInsightNInvoice') : ''));
		}
		$ytd = $byYear[$year][0] ?? 0.0;
		$prevYear = $byYear[$year - 1][0] ?? 0.0;

		// Same period of the last year: the only fair comparison before the year ends
		$sameDay = dol_time_plus_duree($now, -1, 'y');
		$same = $this->db->getRow("SELECT SUM(f.total_ht) as ht FROM ".$p."facture as f WHERE ".$where
			." AND f.datef >= '".$this->db->idate(dol_mktime(0, 0, 0, 1, 1, $year - 1))."' AND f.datef <= '".$this->db->idate($sameDay)."'");
		$samePeriod = is_object($same) ? (float) $same->ht : 0.0;
		$delta = null;
		if ($samePeriod > 0) {
			$pct = (int) round(($ytd - $samePeriod) / $samePeriod * 100);
			$delta = array('text' => ($pct >= 0 ? '+' : '-').abs($pct).' %', 'level' => $pct >= 0 ? 'ok' : 'warning', 'dir' => $pct >= 0 ? 'up' : 'down',
				'title' => $langs->transnoentities('InboxInsightDeltaTitle', $this->money($samePeriod), dol_print_date($sameDay, 'day')));
		}

		// Last twelve months, the current one included
		$from = dol_time_plus_duree(dol_mktime(0, 0, 0, $month, 1, $year), -11, 'm');
		$byMonth = array();
		$rows = $this->db->getRows("SELECT date_format(f.datef, '%Y-%m') as ym, SUM(f.total_ht) as ht FROM ".$p."facture as f WHERE ".$where
			." AND f.datef >= '".$this->db->idate($from)."' GROUP BY date_format(f.datef, '%Y-%m')".$this->db->plimit(13));
		foreach (is_array($rows) ? $rows : array() as $r) {
			$byMonth[(string) $r->ym] = (float) $r->ht;
		}
		$months = array();
		$rolling = 0.0;
		for ($i = 0; $i < 12; $i++) {
			$ts = dol_time_plus_duree($from, $i, 'm');
			$v = $byMonth[dol_print_date($ts, '%Y-%m')] ?? 0.0;
			$rolling += $v;
			$months[] = array('x' => dol_print_date($ts, '%b %Y'), 'v' => round($v, 2), 'text' => dol_print_date($ts, '%B %Y').' : '.$this->money($v));
		}

		$rowsOut = $history;
		$rowsOut[] = $this->row($langs->transnoentities('InboxInsightRevenueTotal'), $this->money($total),
			$langs->transnoentities('InboxInsightRevenueTotalNote', $this->plural($n, 'InboxInsightNInvoice'), dol_print_date($first, '%Y'), $this->money($total / $n)));
		// Their weight among the customers over the same twelve months, for who sees every thirdparty
		$rank = 0;
		if ($rolling > 0 && $this->shown('REVENUE_WEIGHT') && $user->hasRight('societe', 'client', 'voir')) {
			$all = $this->revenueWhere('f', 0)." AND f.datef >= '".$this->db->idate($from)."'";
			$whole = $this->db->getRow("SELECT SUM(f.total_ht) as ht, COUNT(DISTINCT f.fk_soc) as n FROM ".$p."facture as f WHERE ".$all);
			$above = $this->db->getRow("SELECT COUNT(*) as n FROM (SELECT f.fk_soc FROM ".$p."facture as f WHERE ".$all." GROUP BY f.fk_soc HAVING SUM(f.total_ht) > ".number_format($rolling, 2, '.', '').") as t");
			if (is_object($whole) && (float) $whole->ht > 0 && is_object($above)) {
				$rank = (int) $above->n + 1;
				$share = $rolling / (float) $whole->ht * 100;
				$rowsOut[] = $this->row($langs->transnoentities('InboxInsightWeight'), $langs->transnoentities('InboxInsightWeightValue', $share < 1 ? '< 1' : (string) (int) round($share)),
					$langs->transnoentities('InboxInsightWeightNote', $rank, (int) $whole->n));
			}
		}
		// The months they usually buy in: share of each month over the full years of the chart
		$season = null;
		$fullYears = 0;
		$fullCount = 0;
		for ($y = $year - self::YEARS + 1; $y < $year; $y++) {
			$fullYears += empty($byYear[$y][1]) ? 0 : 1;
			$fullCount += $byYear[$y][1] ?? 0;
		}
		if ($fullYears >= 2 && $fullCount >= 6 && $this->shown('REVENUE_SEASON')) {
			$byM = array();
			$rows = $this->db->getRows("SELECT date_format(f.datef, '%m') as m, SUM(f.total_ht) as ht FROM ".$p."facture as f WHERE ".$where
				." AND f.datef >= '".$this->db->idate(dol_mktime(0, 0, 0, 1, 1, $year - self::YEARS + 1))."' AND f.datef < '".$this->db->idate(dol_mktime(0, 0, 0, 1, 1, $year))."'"
				." GROUP BY date_format(f.datef, '%m')".$this->db->plimit(12));
			foreach (is_array($rows) ? $rows : array() as $r) {
				$byM[(int) $r->m] = max(0.0, (float) $r->ht);
			}
			$sumM = array_sum($byM);
			if ($sumM > 0) {
				$seasonBars = array();
				$strong = array();
				for ($m = 1; $m <= 12; $m++) {
					$part = ($byM[$m] ?? 0.0) / $sumM * 100;
					$name = dol_print_date(dol_mktime(12, 0, 0, $m, 1, 2001), '%B');
					$seasonBars[] = array('x' => dol_print_date(dol_mktime(12, 0, 0, $m, 1, 2001), '%b'), 'v' => round($part, 1), 'text' => $langs->transnoentities('InboxInsightSeasonBar', ucfirst($name), (int) round($part)));
					// Half more than an even month
					if ($part >= 12.5) {
						$strong[$m] = $part;
					}
				}
				arsort($strong);
				$strong = array_slice($strong, 0, 4, true);
				ksort($strong);
				$firstFull = max($year - self::YEARS + 1, (int) dol_print_date($first, '%Y'));
				$season = array('label' => $langs->transnoentities('InboxInsightSeason', $firstFull, $year - 1), 'value' => '', 'current' => $month - 1, 'bars' => $seasonBars);
				$rowsOut[] = $this->row($langs->transnoentities('InboxInsightSeasonMonths'), $strong ? implode(', ', array_map(function ($m) {
					return dol_strtolower(dol_print_date(dol_mktime(12, 0, 0, $m, 1, 2001), '%b'));
				}, array_keys($strong))) : $langs->transnoentities('InboxInsightSeasonNone'), isset($strong[$month]) ? $langs->transnoentities('InboxInsightSeasonNow') : '');
			}
		}
		// Margin of the last twelve months: sale price less the cost price kept on each line (a credit note takes it back)
		if ($this->shown('REVENUE_MARGIN') && $this->can($user, 'margin', array(array('margins', 'liretous')))) {
			$m = $this->db->getRow("SELECT SUM(d.total_ht) as ht, SUM(d.total_ht - (CASE WHEN d.total_ht < 0 THEN -1 ELSE 1 END) * COALESCE(d.buy_price_ht, 0) * ABS(d.qty)) as margin,"
				." SUM(CASE WHEN COALESCE(d.buy_price_ht, 0) <> 0 THEN 1 ELSE 0 END) as n_cost FROM ".$p."facturedet as d"
				." INNER JOIN ".$p."facture as f ON f.rowid = d.fk_facture WHERE ".$where." AND f.datef >= '".$this->db->idate($from)."' AND d.special_code = 0");
			if (is_object($m) && (float) $m->ht > 0 && (int) $m->n_cost > 0) {
				$rowsOut[] = $this->row($langs->transnoentities('InboxInsightMargin'), $this->money($m->margin), $langs->transnoentities('InboxInsightMarginRate', (int) round((float) $m->margin / (float) $m->ht * 100)));
			}
		}
		// Credit notes of the last months: returns, disputes
		$since = $this->db->idate(dol_time_plus_duree($now, -self::TOP_PRODUCTS_MONTHS, 'm'));
		$credit = $this->db->getRow("SELECT COUNT(*) as n, SUM(f.total_ht) as ht FROM ".$p."facture as f WHERE ".$where." AND f.type = 2 AND f.datef >= '".$since."'");
		if (is_object($credit) && (int) $credit->n) {
			$rowsOut[] = $this->row($langs->transnoentities('InboxInsightCreditNotes', self::TOP_PRODUCTS_MONTHS), $this->money(abs((float) $credit->ht)), $this->plural((int) $credit->n, 'InboxInsightNCredit'));
		}
		// A customer who stopped buying
		$quiet = (int) floor(($now - $last) / (30.44 * 86400));
		if ($quiet >= self::INACTIVE_MONTHS && in_array((int) $soc->client, array(1, 3), true)) {
			$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightInactive', $quiet), 'level' => 'warning');
		}
		$this->lines[] = $langs->transnoentities('InboxInsightLineRevenue', $year, $this->money($ytd), $year - 1, $this->money($prevYear), $this->money($total));
		$this->kpis[10] = array('label' => $langs->transnoentities('InboxInsightKpiRevenue', $year), 'value' => $this->money($ytd), 'note' => $langs->transnoentities('InboxInsightKpiRevenueNote', $year - 1, $this->money($prevYear)),
			'level' => '', 'delta' => $delta);

		return array('first' => $first, 'last' => $last, 'rank' => $rank, 'section' => $this->section('revenue', $title,
			$langs->transnoentities('InboxInsightSumRevenue', $year, $this->money($ytd), $this->money($total)), $rowsOut, array(
				'url' => DOL_URL_ROOT.'/compta/facture/list.php?socid='.$s, 'open' => true,
				'hero' => array('value' => $this->money($ytd), 'label' => $langs->transnoentities('InboxInsightRevenueYtd', $year), 'delta' => $delta),
				'chart' => array('label' => $langs->transnoentities('InboxInsightChartYears'), 'hint' => $langs->transnoentities('InboxInsightChartHint', $year), 'bars' => $bars),
				'spark' => array('label' => $langs->transnoentities('InboxInsightChartMonths'), 'value' => $this->money($rolling), 'bars' => $months),
				'season' => $season,
			)));
	}

	/**
	 * Orders: the last one, the ones in progress, how many, their average, their usual rhythm, the last shipment
	 *
	 * @param User $user       User
	 * @param int  $s          Thirdparty
	 * @param bool $isCustomer Customer or prospect: « none » is said; nothing for a supplier that never ordered
	 * @return array<string,mixed>|null
	 */
	protected function orders(User $user, $s, $isCustomer)
	{
		global $langs;

		$p = $this->db->prefix();
		$where = "c.fk_soc = ".((int) $s)." AND c.entity IN (".getEntity('commande').")";
		$title = $langs->transnoentities('InboxInsightSecOrders');
		$tot = $this->db->getRow("SELECT COUNT(*) as n, SUM(c.total_ht) as ht, SUM(CASE WHEN c.fk_statut IN (1, 2) THEN 1 ELSE 0 END) as n_open,"
			." SUM(CASE WHEN c.fk_statut IN (1, 2) THEN c.total_ht ELSE 0 END) as ht_open FROM ".$p."commande as c WHERE ".$where." AND c.fk_statut > 0");
		if (!is_object($tot)) {
			return null;
		}
		$n = (int) $tot->n;
		$list = DOL_URL_ROOT.'/commande/list.php?socid='.((int) $s);
		if (!$n && !$isCustomer) {
			return null;
		}
		if (!$n) {
			return $this->section('orders', $title, $langs->transnoentities('InboxInsightNoneF'), array($this->row($langs->transnoentities('InboxInsightOrderLast'), $langs->transnoentities('InboxInsightNoneF'))), array('url' => $list));
		}
		$rows = array();
		$sum = array();
		$open = (int) $tot->n_open;
		// The dates of the last orders: the last one, and the usual time between two of them
		$recent = $this->db->getRows("SELECT c.rowid, c.ref, c.date_commande, c.total_ht, c.fk_statut FROM ".$p."commande as c WHERE ".$where." AND c.fk_statut > 0 AND c.date_commande IS NOT NULL"
			." ORDER BY c.date_commande DESC, c.rowid DESC".$this->db->plimit(self::RHYTHM_ORDERS));
		$recent = is_array($recent) ? $recent : array();
		$lastDate = 0;
		if ($recent) {
			$last = $recent[0];
			$lastDate = $this->db->jdate($last->date_commande);
			$rows[] = $this->row($langs->transnoentities('InboxInsightOrderLast'), dol_print_date($lastDate, 'day'), $this->ago($lastDate).' · '.$last->ref.' · '.$this->money($last->total_ht),
				'', DOL_URL_ROOT.'/commande/card.php?id='.((int) $last->rowid));
			$this->lines[] = $langs->transnoentities('InboxInsightLineOrders', dol_print_date($lastDate, 'day'), $open);
			$this->kpis[30] = array('label' => $langs->transnoentities('InboxInsightKpiLastOrder'), 'value' => $this->ago($lastDate),
				'note' => $open ? $langs->transnoentities('InboxInsightSumOpen', $open) : dol_print_date($lastDate, 'day'), 'level' => '');
			$sum[] = $langs->transnoentities('InboxInsightSumLast', $this->ago($lastDate));
		}
		$refs = array();
		foreach ($recent as $r) {
			if (in_array((int) $r->fk_statut, array(1, 2), true) && count($refs) < 3) {
				$refs[] = (string) $r->ref;
			}
		}
		$rows[] = $this->row($langs->transnoentities('InboxInsightOrderOpen'), $open ? $this->money($tot->ht_open) : $langs->transnoentities('InboxInsightNoneF'),
			$open ? $this->plural($open, 'InboxInsightNOrder').($refs ? ' · '.implode(', ', $refs).($open > count($refs) ? '…' : '') : '') : '', $open ? 'info' : '', $list.'&search_status=-2');
		if ($open) {
			array_unshift($sum, $langs->transnoentities('InboxInsightSumOpen', $open));
		}
		// Deliveries promised and not done yet; else the next one planned
		$sumLevel = '';
		if ($open && $this->shown('ORDER_DELIVERY')) {
			$today = dol_get_first_hour(dol_now());
			$due = $this->db->getRows("SELECT c.rowid, c.ref, c.date_livraison FROM ".$p."commande as c WHERE ".$where." AND c.fk_statut IN (1, 2) AND c.date_livraison IS NOT NULL"
				." ORDER BY c.date_livraison ASC".$this->db->plimit(50));
			$lateOrders = array();
			$next = null;
			foreach (is_array($due) ? $due : array() as $r) {
				if ($this->db->jdate($r->date_livraison) < $today) {
					$lateOrders[] = $r;
				} elseif ($next === null) {
					$next = $r;
				}
			}
			if ($lateOrders) {
				$days = max(1, (int) round(($today - $this->db->jdate($lateOrders[0]->date_livraison)) / 86400));
				$rows[] = $this->row($langs->transnoentities('InboxInsightDeliveryLate'), $this->plural(count($lateOrders), 'InboxInsightNOrder'),
					$langs->transnoentities('InboxInsightInvoiceLateNote', $days).' · '.implode(', ', array_map(function ($r) {
						return (string) $r->ref;
					}, array_slice($lateOrders, 0, 3))).(count($lateOrders) > 3 ? '…' : ''),
					'warning', count($lateOrders) === 1 ? DOL_URL_ROOT.'/commande/card.php?id='.((int) $lateOrders[0]->rowid) : $list.'&search_status=-2');
				$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightAlertDelivery', $days), 'level' => 'warning');
				array_unshift($sum, $langs->transnoentities('InboxInsightSumDeliveryLate', count($lateOrders)));
				$sumLevel = 'warning';
			}
			if ($next) {
				$d = $this->db->jdate($next->date_livraison);
				$rows[] = $this->row($langs->transnoentities('InboxInsightDeliveryNext'), dol_print_date($d, 'day'), $this->ago($d).' · '.$next->ref, '', DOL_URL_ROOT.'/commande/card.php?id='.((int) $next->rowid));
			}
			// What is left to ship: validated and nothing sent (1), partly sent (2)
			if ($this->can($user, 'expedition', array(array('expedition', 'lire')))) {
				$ship = $this->db->getRow("SELECT SUM(CASE WHEN c.fk_statut = 2 THEN 1 ELSE 0 END) as n_part FROM ".$p."commande as c WHERE ".$where." AND c.fk_statut IN (1, 2)");
				$rows[] = $this->row($langs->transnoentities('InboxInsightToShip'), $this->plural($open, 'InboxInsightNOrder'),
					is_object($ship) && (int) $ship->n_part ? $langs->transnoentities('InboxInsightToShipNote', (int) $ship->n_part) : '');
			}
		}
		$rows[] = $this->row($langs->transnoentities('InboxInsightOrderTotal'), (string) $n, $langs->transnoentities('InboxInsightAverage', $this->money((float) $tot->ht / $n)));
		if (count($recent) >= 3 && $this->shown('ORDER_RHYTHM')) {
			$span = ($lastDate - $this->db->jdate($recent[count($recent) - 1]->date_commande)) / 86400;
			$every = (int) round($span / (count($recent) - 1));
			if ($every >= 1) {
				$since = (int) round((dol_now() - $lastDate) / 86400);
				$overdue = $since > 2 * $every && $every <= 366;
				$rows[] = $this->row($langs->transnoentities('InboxInsightOrderRhythm'), $langs->transnoentities('InboxInsightOrderRhythmValue', $every),
					$overdue ? $langs->transnoentities('InboxInsightOrderOverdue', $since) : '', $overdue ? 'warning' : '');
				if ($overdue) {
					$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightAlertRhythm'), 'level' => 'warning');
				}
			}
		}
		if ($this->shown('ORDER_DELIVERY') && $this->can($user, 'expedition', array(array('expedition', 'lire')))) {
			$ship = $this->db->getRow("SELECT e.rowid, e.ref, e.tracking_number, COALESCE(e.date_expedition, e.date_valid, e.date_creation) as d FROM ".$p."expedition as e"
				." WHERE e.fk_soc = ".((int) $s)." AND e.entity IN (".getEntity('expedition').") AND e.fk_statut > 0 ORDER BY d DESC, e.rowid DESC");
			if (is_object($ship) && $ship->d) {
				$d = $this->db->jdate($ship->d);
				$rows[] = $this->row($langs->transnoentities('InboxInsightShipLast'), dol_print_date($d, 'day'), $this->ago($d).' · '.$ship->ref.(trim((string) $ship->tracking_number) !== '' ? ' · '.dol_trunc((string) $ship->tracking_number, 30) : ''),
					'', DOL_URL_ROOT.'/expedition/card.php?id='.((int) $ship->rowid));
			}
		}

		return $this->section('orders', $title, implode(' · ', $sum), $rows, array('url' => $list, 'sumLevel' => $sumLevel, 'open' => $sumLevel !== ''));
	}

	/**
	 * Proposals: the open ones, the share that gets signed
	 *
	 * @param int $s Thirdparty
	 * @return array<string,mixed>|null Null when there is none at all
	 */
	protected function proposals($s)
	{
		global $langs;

		$p = $this->db->prefix();
		$tot = $this->db->getRow("SELECT SUM(CASE WHEN pr.fk_statut = 1 THEN 1 ELSE 0 END) as n_open, SUM(CASE WHEN pr.fk_statut = 1 THEN pr.total_ht ELSE 0 END) as ht_open,"
			." SUM(CASE WHEN pr.fk_statut IN (2, 4) THEN 1 ELSE 0 END) as n_signed, SUM(CASE WHEN pr.fk_statut = 3 THEN 1 ELSE 0 END) as n_refused, MAX(pr.datep) as last_date"
			." FROM ".$p."propal as pr WHERE pr.fk_soc = ".((int) $s)." AND pr.entity IN (".getEntity('propal').") AND pr.fk_statut > 0");
		if (!is_object($tot) || !$tot->last_date) {
			return null;
		}
		$list = DOL_URL_ROOT.'/comm/propal/list.php?socid='.((int) $s);
		$open = (int) $tot->n_open;
		$sum = array($open ? $langs->transnoentities('InboxInsightSumOpenAmount', $open, $this->money($tot->ht_open)) : $langs->transnoentities('InboxInsightSumNoneOpen'));
		$rows = array($this->row($langs->transnoentities('InboxInsightPropalOpen'), $open ? $this->money($tot->ht_open) : $langs->transnoentities('InboxInsightNone'), $open ? $this->plural($open, 'InboxInsightNPropal') : '',
			$open ? 'info' : '', $list.'&search_status=1'));
		// Open proposals whose validity ends soon, or is over: to chase
		$sumLevel = '';
		if ($open && $this->shown('PROPAL_EXPIRE')) {
			$today = dol_get_first_hour(dol_now());
			$ends = $this->db->getRows("SELECT pr.rowid, pr.ref, pr.fin_validite FROM ".$p."propal as pr WHERE pr.fk_soc = ".((int) $s)." AND pr.entity IN (".getEntity('propal').") AND pr.fk_statut = 1"
				." AND pr.fin_validite IS NOT NULL ORDER BY pr.fin_validite ASC".$this->db->plimit(50));
			$expired = array();
			$soon = array();
			foreach (is_array($ends) ? $ends : array() as $r) {
				$end = $this->db->jdate($r->fin_validite);
				if ($end < $today) {
					$expired[] = $r;
				} elseif ($end <= $today + self::PROPAL_EXPIRE_DAYS * 86400) {
					$soon[] = $r;
				}
			}
			if ($soon) {
				$end = $this->db->jdate($soon[0]->fin_validite);
				$rows[] = $this->row($langs->transnoentities('InboxInsightPropalSoon'), $this->plural(count($soon), 'InboxInsightNPropal'),
					$langs->transnoentities('InboxInsightPropalSoonNote', dol_print_date($end, 'day'), $this->ago($end)).' · '.$soon[0]->ref, 'warning', DOL_URL_ROOT.'/comm/propal/card.php?id='.((int) $soon[0]->rowid));
				$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightAlertPropalSoon', $this->ago($end)), 'level' => 'info');
				$sum[] = $langs->transnoentities('InboxInsightSumExpiring', count($soon));
				$sumLevel = 'warning';
			}
			if ($expired) {
				$rows[] = $this->row($langs->transnoentities('InboxInsightPropalExpired'), $this->plural(count($expired), 'InboxInsightNPropal'), implode(', ', array_map(function ($r) {
					return (string) $r->ref;
				}, array_slice($expired, 0, 3))).(count($expired) > 3 ? '…' : ''), 'warning', $list.'&search_status=1');
				$sumLevel = 'warning';
			}
		}
		$decided = (int) $tot->n_signed + (int) $tot->n_refused;
		if ($decided >= 3) {
			$rate = round((int) $tot->n_signed / $decided * 100);
			$rows[] = $this->row($langs->transnoentities('InboxInsightPropalRate'), $rate.' %', $langs->transnoentities('InboxInsightPropalRateNote', (int) $tot->n_signed, $decided));
			$sum[] = $langs->transnoentities('InboxInsightSumRate', $rate);
		}
		$d = $this->db->jdate($tot->last_date);
		$rows[] = $this->row($langs->transnoentities('InboxInsightPropalLast'), dol_print_date($d, 'day'), $this->ago($d));

		return $this->section('proposals', $langs->transnoentities('InboxInsightSecProposals'), implode(' · ', $sum), $rows, array('url' => $list, 'sumLevel' => $sumLevel));
	}

	/**
	 * Invoices: the last one, what is left to pay, what is late, credits to use, how long they take to pay
	 *
	 * @param object $soc Thirdparty
	 * @return array<string,mixed>|null Null when there is none at all
	 */
	protected function invoices($soc)
	{
		global $langs;

		$p = $this->db->prefix();
		$s = (int) $soc->rowid;
		$list = DOL_URL_ROOT.'/compta/facture/list.php?socid='.$s;
		$base = "f.fk_soc = ".$s." AND f.entity IN (".getEntity('invoice').")";
		$last = $this->db->getRow("SELECT f.rowid, f.ref, f.datef, f.total_ht FROM ".$p."facture as f WHERE ".$base." AND f.fk_statut > 0 AND f.type IN (0, 1, 3, 5)"
			." ORDER BY f.datef DESC, f.rowid DESC");
		if (!is_object($last)) {
			return null;
		}
		$rows = array();
		$d = $this->db->jdate($last->datef);
		$rows[] = $this->row($langs->transnoentities('InboxInsightInvoiceLast'), dol_print_date($d, 'day'), $this->ago($d).' · '.$last->ref.' · '.$this->money($last->total_ht),
			'', DOL_URL_ROOT.'/compta/facture/card.php?facid='.((int) $last->rowid));

		// Left to pay of an invoice: its payments and the credit notes or deposits used on it taken away
		$rest = "(f.total_ttc - COALESCE((SELECT SUM(pf.amount) FROM ".$p."paiement_facture as pf WHERE pf.fk_facture = f.rowid), 0)"
			." - COALESCE((SELECT SUM(rc.amount_ttc) FROM ".$p."societe_remise_except as rc WHERE rc.fk_facture = f.rowid), 0))";
		$today = $this->db->idate(dol_get_first_hour(dol_now()));
		$late = "f.date_lim_reglement < '".$today."'";
		$unpaid = " FROM ".$p."facture as f WHERE ".$base." AND f.fk_statut = 1 AND f.paye = 0 AND f.type IN (0, 1, 3, 5)";
		$open = $this->db->getRow("SELECT COUNT(*) as n, SUM(".$rest.") as amount, SUM(CASE WHEN ".$late." THEN 1 ELSE 0 END) as n_late,"
			." SUM(CASE WHEN ".$late." THEN ".$rest." ELSE 0 END) as amount_late, MIN(CASE WHEN ".$late." THEN f.date_lim_reglement ELSE NULL END) as oldest".$unpaid);
		$nOpen = is_object($open) ? (int) $open->n : 0;
		$nLate = is_object($open) ? (int) $open->n_late : 0;
		$amountOpen = is_object($open) ? (float) $open->amount : 0.0;
		$rows[] = $this->row($langs->transnoentities('InboxInsightInvoiceOpen'), $this->money($amountOpen),
			$nOpen ? $this->plural($nOpen, 'InboxInsightNInvoice').' · '.$langs->transnoentities('InboxInsightInclTax') : '', $nOpen ? 'info' : '', $list.'&search_status=1');
		$sumLevel = '';
		$sum = array($nOpen ? $langs->transnoentities('InboxInsightSumDue', $this->money($amountOpen)) : $langs->transnoentities('InboxInsightSumNothingDue'));
		if ($nLate) {
			$oldest = $this->db->jdate($open->oldest);
			$days = max(1, (int) round((dol_get_first_hour(dol_now()) - $oldest) / 86400));
			$refs = $this->db->getRows("SELECT f.ref".$unpaid." AND ".$late." ORDER BY f.date_lim_reglement ASC".$this->db->plimit(3));
			$refList = implode(', ', array_map(function ($r) {
				return (string) $r->ref;
			}, is_array($refs) ? $refs : array()));
			$rows[] = $this->row($langs->transnoentities('InboxInsightInvoiceLate'), $this->money($open->amount_late),
				$this->plural($nLate, 'InboxInsightNInvoice').' · '.$langs->transnoentities('InboxInsightInvoiceLateNote', $days).($refList !== '' ? ' · '.$refList.($nLate > 3 ? '…' : '') : ''),
				'danger', $list.'&search_status=1&search_option=late');
			$this->alerts[] = array('label' => $this->plural($nLate, 'InboxInsightAlertLate').' · '.$this->money($open->amount_late), 'level' => 'danger');
			$sum[] = $langs->transnoentities('InboxInsightSumLate', $this->money($open->amount_late));
			$sumLevel = 'danger';
		} else {
			$rows[] = $this->row($langs->transnoentities('InboxInsightInvoiceLate'), $langs->transnoentities('InboxInsightNone'), '', 'ok');
		}
		$limit = (string) $soc->outstanding_limit;
		if ($limit !== '' && (float) $limit > 0) {
			$over = $amountOpen > (float) $limit;
			$rows[] = $this->row($langs->transnoentities('InboxInsightOutstanding'), $this->money($amountOpen).' / '.$this->money($limit), $over ? $langs->transnoentities('InboxInsightOverLimit') : '', $over ? 'danger' : '');
			if ($over) {
				$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightOverLimit'), 'level' => 'danger');
				$sumLevel = 'danger';
			}
		}
		// Credit notes and deposits not used yet: to offer on the next invoice
		$credit = $this->db->getRow("SELECT SUM(rc.amount_ttc) as amount FROM ".$p."societe_remise_except as rc WHERE rc.fk_soc = ".$s." AND rc.entity IN (".getEntity('invoice').")"
			." AND rc.discount_type = 0 AND rc.fk_facture IS NULL AND rc.fk_facture_line IS NULL");
		if (is_object($credit) && (float) $credit->amount > 0) {
			$rows[] = $this->row($langs->transnoentities('InboxInsightCreditAvailable'), $this->money($credit->amount), $langs->transnoentities('InboxInsightInclTax'), 'info', DOL_URL_ROOT.'/comm/remx.php?id='.$s);
		}
		$this->lines[] = $langs->transnoentities('InboxInsightLineInvoices', $this->money($amountOpen), $this->plural($nOpen, 'InboxInsightNInvoice'), $nLate);
		$this->kpis[20] = array('label' => $langs->transnoentities('InboxInsightKpiDue'), 'value' => $this->money($amountOpen),
			'note' => $nLate ? $langs->transnoentities('InboxInsightSumLate', $this->money($open->amount_late)) : ($nOpen ? $this->plural($nOpen, 'InboxInsightNInvoice') : $langs->transnoentities('InboxInsightKpiDueNone')),
			'level' => $nLate ? 'danger' : ($nOpen ? '' : 'ok'));

		// How long they take to pay: date of the invoice to its last payment, and against the due date
		$since = $this->db->idate(dol_time_plus_duree(dol_now(), -self::DELAY_MONTHS, 'm'));
		$paid = !$this->shown('PAY_DELAY') ? array() : $this->db->getRows("SELECT f.rowid, f.datef, f.date_lim_reglement, MAX(pa.datep) as paid_date FROM ".$p."facture as f"
			." INNER JOIN ".$p."paiement_facture as pf ON pf.fk_facture = f.rowid INNER JOIN ".$p."paiement as pa ON pa.rowid = pf.fk_paiement"
			." WHERE ".$base." AND f.fk_statut = 2 AND f.paye = 1 AND f.type IN (0, 1) AND f.datef >= '".$since."'"
			." GROUP BY f.rowid, f.datef, f.date_lim_reglement ORDER BY f.datef DESC".$this->db->plimit(self::DELAY_INVOICES));
		$delays = array();
		$lates = array();
		foreach (is_array($paid) ? $paid : array() as $r) {
			$paidAt = $this->db->jdate($r->paid_date);
			$delays[] = max(0, ($paidAt - $this->db->jdate($r->datef)) / 86400);
			if ($r->date_lim_reglement) {
				$lates[] = ($paidAt - $this->db->jdate($r->date_lim_reglement)) / 86400;
			}
		}
		if (count($delays) >= 2) {
			$avg = (int) round(array_sum($delays) / count($delays));
			$avgLate = $lates ? (int) round(array_sum($lates) / count($lates)) : 0;
			$slow = $avgLate > self::SLOW_PAYER_DAYS;
			$rows[] = $this->row($langs->transnoentities('InboxInsightPayDelay'), $langs->transnoentities('InboxInsightDays', $avg),
				$langs->transnoentities($avgLate > 0 ? 'InboxInsightPayLate' : 'InboxInsightPayOnTime', $avgLate > 0 ? $avgLate : '', $this->plural(count($delays), 'InboxInsightNInvoice')),
				$slow ? 'warning' : ($avgLate <= 0 ? 'ok' : ''));
			if ($slow) {
				$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightAlertSlowPayer', $avgLate), 'level' => 'warning');
			}
		}

		return $this->section('invoices', $langs->transnoentities('InboxInsightSecInvoices'), implode(' · ', $sum), $rows, array('url' => $list, 'sumLevel' => $sumLevel, 'open' => $sumLevel === 'danger'));
	}

	/**
	 * Tickets: open ones (the last three named), how many, the last one
	 *
	 * @param int $s Thirdparty
	 * @return array<string,mixed>|null Null when there is none at all
	 */
	protected function tickets($s)
	{
		global $langs;

		$p = $this->db->prefix();
		$where = "t.fk_soc = ".((int) $s)." AND t.entity IN (".getEntity('ticket').")";
		// Closed (8) and cancelled (9) apart
		$tot = $this->db->getRow("SELECT COUNT(*) as n, SUM(CASE WHEN t.fk_statut NOT IN (8, 9) THEN 1 ELSE 0 END) as n_open, MAX(t.datec) as last_date FROM ".$p."ticket as t WHERE ".$where);
		if (!is_object($tot) || !(int) $tot->n) {
			return null;
		}
		$list = DOL_URL_ROOT.'/ticket/list.php?socid='.((int) $s);
		$open = (int) $tot->n_open;
		$d = $this->db->jdate($tot->last_date);
		$rows = array($this->row($langs->transnoentities('InboxInsightTicketOpen'), (string) $open, '', $open ? 'info' : '', $list.'&search_fk_statut[]=openall'));
		if ($open) {
			$this->alerts[] = array('label' => $this->plural($open, 'InboxInsightAlertTicket'), 'level' => 'info');
			$found = $this->db->getRows("SELECT t.rowid, t.ref, t.subject, t.datec FROM ".$p."ticket as t WHERE ".$where." AND t.fk_statut NOT IN (8, 9) ORDER BY t.datec DESC".$this->db->plimit(3));
			foreach (is_array($found) ? $found : array() as $r) {
				$rows[] = $this->row(dol_trunc(trim(dol_string_nohtmltag((string) $r->subject, 1)), 60), dol_print_date($this->db->jdate($r->datec), '%d/%m/%y'), (string) $r->ref, '',
					DOL_URL_ROOT.'/ticket/card.php?id='.((int) $r->rowid), true);
			}
		}
		$rows[] = $this->row($langs->transnoentities('InboxInsightTicketTotal'), (string) (int) $tot->n, $langs->transnoentities('InboxInsightTicketLast', dol_print_date($d, 'day'), $this->ago($d)));

		return $this->section('tickets', $langs->transnoentities('InboxInsightSecTickets'), $langs->transnoentities('InboxInsightSumTickets', $open, (int) $tot->n), $rows, array('url' => $list));
	}

	/**
	 * Agenda: the next event planned with them and the last one (events written by Dolibarr itself apart)
	 *
	 * @param User $user User
	 * @param int  $s    Thirdparty
	 * @return array<string,mixed>|null Null when there is none
	 */
	protected function agenda(User $user, $s)
	{
		global $langs;

		$p = $this->db->prefix();
		$from = " FROM ".$p."actioncomm as a LEFT JOIN ".$p."c_actioncomm as ca ON ca.id = a.fk_action WHERE a.fk_soc = ".((int) $s)." AND a.entity IN (".getEntity('agenda').")"
			." AND (ca.type IS NULL OR ca.type <> 'systemauto')";
		// Without the right on the events of the others: his own only
		if (!$user->hasRight('agenda', 'allactions', 'read')) {
			$from .= " AND (a.fk_user_author = ".((int) $user->id)." OR a.fk_user_action = ".((int) $user->id).")";
		}
		$now = $this->db->idate(dol_now());
		$next = $this->db->getRow("SELECT a.id, a.label, a.datep, ca.code".$from." AND a.datep >= '".$now."' ORDER BY a.datep ASC");
		$last = $this->db->getRow("SELECT a.id, a.label, a.datep, ca.code".$from." AND a.datep < '".$now."' ORDER BY a.datep DESC");
		$rows = array();
		$sum = array();
		foreach (array('InboxInsightEventNext' => $next, 'InboxInsightEventLast' => $last) as $key => $ev) {
			if (!is_object($ev) || !$ev->datep) {
				continue;
			}
			$d = $this->db->jdate($ev->datep);
			$k = 'Action'.$ev->code;
			$type = (string) $ev->code !== '' && $langs->transnoentities($k) !== $k ? $langs->transnoentities($k) : '';
			$label = trim(dol_string_nohtmltag((string) $ev->label, 1));
			$rows[] = $this->row($langs->transnoentities($key), dol_print_date($d, 'day'), implode(' · ', array_filter(array($this->ago($d), $type, dol_trunc($label, 60)))),
				$key === 'InboxInsightEventNext' ? 'info' : '', DOL_URL_ROOT.'/comm/action/card.php?id='.((int) $ev->id));
			$sum[] = $langs->transnoentities($key === 'InboxInsightEventNext' ? 'InboxInsightSumNext' : 'InboxInsightSumLastEvent', dol_print_date($d, '%d/%m/%y'));
		}
		if (is_object($next) && $next->datep) {
			$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightAlertEvent', dol_print_date($this->db->jdate($next->datep), '%d/%m')), 'level' => 'info');
		}

		return $rows ? $this->section('agenda', $langs->transnoentities('InboxInsightSecAgenda'), implode(' · ', $sum), $rows, array('url' => DOL_URL_ROOT.'/comm/action/list.php?socid='.((int) $s))) : null;
	}

	/**
	 * Projects: the open ones (three named), the opportunities still open
	 *
	 * @param User $user User
	 * @param int  $s    Thirdparty
	 * @return array<string,mixed>|null Null when there is none
	 */
	protected function projects(User $user, $s)
	{
		global $langs;

		$p = $this->db->prefix();
		$where = "pj.fk_soc = ".((int) $s)." AND pj.entity IN (".getEntity('project').") AND pj.fk_statut = 1";
		// Without the right on every project: the public ones only
		if (!$user->hasRight('projet', 'all', 'lire')) {
			$where .= " AND pj.public = 1";
		}
		$opp = "pj.usage_opportunity = 1 AND (ls.code IS NULL OR ls.code NOT IN ('WON', 'LOST'))";
		$tot = $this->db->getRow("SELECT COUNT(*) as n, SUM(CASE WHEN ".$opp." THEN 1 ELSE 0 END) as n_opp, SUM(CASE WHEN ".$opp." THEN COALESCE(pj.opp_amount, 0) ELSE 0 END) as opp"
			." FROM ".$p."projet as pj LEFT JOIN ".$p."c_lead_status as ls ON ls.rowid = pj.fk_opp_status WHERE ".$where);
		if (!is_object($tot) || !(int) $tot->n) {
			return null;
		}
		$list = DOL_URL_ROOT.'/projet/list.php?socid='.((int) $s);
		$rows = array($this->row($langs->transnoentities('InboxInsightProjectOpen'), (string) (int) $tot->n, '', 'info', $list.'&search_status=1'));
		$sum = array($langs->transnoentities('InboxInsightSumProjects', (int) $tot->n));
		if ((int) $tot->n_opp && (float) $tot->opp > 0) {
			$rows[] = $this->row($langs->transnoentities('InboxInsightProjectOpp'), $this->money($tot->opp), $langs->transnoentities('InboxInsightProjectOppNote', (int) $tot->n_opp), 'info');
			$sum[] = $this->money($tot->opp);
		}
		$found = $this->db->getRows("SELECT pj.rowid, pj.ref, pj.title, pj.dateo FROM ".$p."projet as pj WHERE ".$where." ORDER BY pj.rowid DESC".$this->db->plimit(3));
		foreach (is_array($found) ? $found : array() as $r) {
			$rows[] = $this->row(dol_trunc(trim(dol_string_nohtmltag((string) $r->title, 1)), 60), $r->dateo ? dol_print_date($this->db->jdate($r->dateo), '%d/%m/%y') : '', (string) $r->ref, '',
				DOL_URL_ROOT.'/projet/card.php?id='.((int) $r->rowid), true);
		}

		return $this->section('projects', $langs->transnoentities('InboxInsightSecProjects'), implode(' · ', $sum), $rows, array('url' => $list));
	}

	/**
	 * Contracts: services running, the next one to end, the ones that ended without being closed
	 *
	 * @param int $s Thirdparty
	 * @return array<string,mixed>|null Null when there is none
	 */
	protected function contracts($s)
	{
		global $langs;

		$p = $this->db->prefix();
		$now = $this->db->idate(dol_now());
		// Lines of services running (4) of the validated contracts
		$tot = $this->db->getRow("SELECT COUNT(DISTINCT c.rowid) as n, COUNT(cd.rowid) as n_lines, SUM(CASE WHEN cd.date_fin_validite < '".$now."' THEN 1 ELSE 0 END) as n_expired,"
			." MIN(CASE WHEN cd.date_fin_validite >= '".$now."' THEN cd.date_fin_validite ELSE NULL END) as next_end"
			." FROM ".$p."contrat as c INNER JOIN ".$p."contratdet as cd ON cd.fk_contrat = c.rowid AND cd.statut = 4"
			." WHERE c.fk_soc = ".((int) $s)." AND c.entity IN (".getEntity('contract').") AND c.statut = 1");
		if (!is_object($tot) || !(int) $tot->n) {
			return null;
		}
		$list = DOL_URL_ROOT.'/contrat/list.php?socid='.((int) $s);
		$rows = array($this->row($langs->transnoentities('InboxInsightContractActive'), (string) (int) $tot->n, $langs->transnoentities('InboxInsightContractLines', (int) $tot->n_lines), 'info', $list));
		$sum = array($langs->transnoentities('InboxInsightSumContracts', (int) $tot->n));
		if ($tot->next_end) {
			$d = $this->db->jdate($tot->next_end);
			$rows[] = $this->row($langs->transnoentities('InboxInsightContractNextEnd'), dol_print_date($d, 'day'), $this->ago($d));
			$sum[] = $langs->transnoentities('InboxInsightSumEnd', dol_print_date($d, '%d/%m/%y'));
		}
		if ((int) $tot->n_expired) {
			$rows[] = $this->row($langs->transnoentities('InboxInsightContractExpired'), (string) (int) $tot->n_expired, '', 'warning');
			$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightAlertContract', (int) $tot->n_expired), 'level' => 'warning');
		}

		return $this->section('contracts', $langs->transnoentities('InboxInsightSecContracts'), implode(' · ', $sum), $rows, array('url' => $list, 'sumLevel' => (int) $tot->n_expired ? 'warning' : ''));
	}

	/**
	 * Interventions: the ones in progress, the last one
	 *
	 * @param int $s Thirdparty
	 * @return array<string,mixed>|null Null when there is none
	 */
	protected function interventions($s)
	{
		global $langs;

		$tot = $this->db->getRow("SELECT COUNT(*) as n, SUM(CASE WHEN fi.fk_statut = 1 THEN 1 ELSE 0 END) as n_open, MAX(COALESCE(fi.dateo, fi.date_valid, fi.datec)) as last_date"
			." FROM ".$this->db->prefix()."fichinter as fi WHERE fi.fk_soc = ".((int) $s)." AND fi.entity IN (".getEntity('intervention').") AND fi.fk_statut > 0");
		if (!is_object($tot) || !(int) $tot->n) {
			return null;
		}
		$list = DOL_URL_ROOT.'/fichinter/list.php?socid='.((int) $s);
		$open = (int) $tot->n_open;
		$rows = array($this->row($langs->transnoentities('InboxInsightInterOpen'), (string) $open, '', $open ? 'info' : '', $list.'&search_status=1'));
		$note = '';
		if ($tot->last_date) {
			$d = $this->db->jdate($tot->last_date);
			$note = $langs->transnoentities('InboxInsightTicketLast', dol_print_date($d, 'day'), $this->ago($d));
		}
		$rows[] = $this->row($langs->transnoentities('InboxInsightInterTotal'), (string) (int) $tot->n, $note);

		return $this->section('interventions', $langs->transnoentities('InboxInsightSecInterventions'), $langs->transnoentities('InboxInsightSumTickets', $open, (int) $tot->n), $rows, array('url' => $list));
	}

	/**
	 * What they buy most: products of the invoices of the last months, by amount
	 *
	 * @param int $s Thirdparty
	 * @return array<string,mixed>|null Null when there is none
	 */
	protected function products($s)
	{
		global $langs;

		$p = $this->db->prefix();
		$since = $this->db->idate(dol_time_plus_duree(dol_now(), -self::TOP_PRODUCTS_MONTHS, 'm'));
		$found = $this->db->getRows("SELECT pd.rowid, pd.ref, pd.label, SUM(d.total_ht) as ht, SUM(d.qty) as qty FROM ".$p."facturedet as d"
			." INNER JOIN ".$p."facture as f ON f.rowid = d.fk_facture INNER JOIN ".$p."product as pd ON pd.rowid = d.fk_product"
			." WHERE ".$this->revenueWhere('f', $s)." AND f.datef >= '".$since."' AND pd.entity IN (".getEntity('product').")"
			." GROUP BY pd.rowid, pd.ref, pd.label HAVING SUM(d.total_ht) > 0 ORDER BY ht DESC".$this->db->plimit(self::TOP_PRODUCTS));
		$rows = array();
		$names = array();
		foreach (is_array($found) ? $found : array() as $r) {
			$label = (string) ($r->label !== '' && $r->label !== null ? $r->label : $r->ref);
			$names[] = dol_trunc($label, 30);
			$rows[] = $this->row(dol_trunc($label, 48), $this->money($r->ht), $r->ref.' · '.$langs->transnoentities('InboxInsightQty', $this->number($r->qty)), '', DOL_URL_ROOT.'/product/card.php?id='.((int) $r->rowid), true);
		}

		return $rows ? $this->section('products', $langs->transnoentities('InboxInsightSecProducts', self::TOP_PRODUCTS_MONTHS), $names[0], $rows) : null;
	}

	/**
	 * A supplier: what we buy from them, orders in progress, invoices to pay
	 *
	 * @param User $user User
	 * @param int  $s    Thirdparty
	 * @return array<string,mixed>|null
	 */
	protected function supplier(User $user, $s)
	{
		global $langs;

		$p = $this->db->prefix();
		$rows = array();
		$sum = array();
		if ($this->can($user, 'supplier_invoice', array(array('fournisseur', 'facture', 'lire'), array('supplier_invoice', 'lire')))) {
			$year = (int) dol_print_date(dol_now(), '%Y');
			$base = "ff.fk_soc = ".((int) $s)." AND ff.entity IN (".getEntity('supplier_invoice').")";
			$list = DOL_URL_ROOT.'/fourn/facture/list.php?socid='.((int) $s);
			$tot = $this->db->getRow("SELECT COUNT(*) as n, SUM(ff.total_ht) as ht,"
				." SUM(CASE WHEN ff.datef >= '".$this->db->idate(dol_mktime(0, 0, 0, 1, 1, $year))."' THEN ff.total_ht ELSE 0 END) as ht_year,"
				." SUM(CASE WHEN ff.datef >= '".$this->db->idate(dol_mktime(0, 0, 0, 1, 1, $year - 1))."' AND ff.datef < '".$this->db->idate(dol_mktime(0, 0, 0, 1, 1, $year))."' THEN ff.total_ht ELSE 0 END) as ht_prev,"
				." MAX(ff.datef) as last_date FROM ".$p."facture_fourn as ff WHERE ".$base." AND ff.fk_statut IN (1, 2) AND ff.type IN (0, 1, 2)");
			if (is_object($tot) && (int) $tot->n) {
				$rows[] = $this->row($langs->transnoentities('InboxInsightPurchaseYear', $year), $this->money($tot->ht_year), $langs->transnoentities('InboxInsightPurchasePrev', $year - 1, $this->money($tot->ht_prev)), '', $list);
				$rows[] = $this->row($langs->transnoentities('InboxInsightPurchaseTotal'), $this->money($tot->ht), $this->plural((int) $tot->n, 'InboxInsightNInvoice'));
				$sum[] = $langs->transnoentities('InboxInsightSumPurchase', $year, $this->money($tot->ht_year));
				$this->kpis[15] = array('label' => $langs->transnoentities('InboxInsightKpiPurchase', $year), 'value' => $this->money($tot->ht_year),
					'note' => $langs->transnoentities('InboxInsightKpiRevenueNote', $year - 1, $this->money($tot->ht_prev)), 'level' => '');
				if ($tot->last_date) {
					$d = $this->db->jdate($tot->last_date);
					$rows[] = $this->row($langs->transnoentities('InboxInsightPurchaseLast'), dol_print_date($d, 'day'), $this->ago($d));
				}
			}
			$rest = "(ff.total_ttc - COALESCE((SELECT SUM(pf.amount) FROM ".$p."paiementfourn_facturefourn as pf WHERE pf.fk_facturefourn = ff.rowid), 0))";
			$today = $this->db->idate(dol_get_first_hour(dol_now()));
			$open = $this->db->getRow("SELECT COUNT(*) as n, SUM(".$rest.") as amount, SUM(CASE WHEN ff.date_lim_reglement < '".$today."' THEN 1 ELSE 0 END) as n_late"
				." FROM ".$p."facture_fourn as ff WHERE ".$base." AND ff.fk_statut = 1 AND ff.paye = 0 AND ff.type IN (0, 1, 3)");
			if (is_object($open) && (int) $open->n) {
				$nLate = (int) $open->n_late;
				$rows[] = $this->row($langs->transnoentities('InboxInsightPurchaseToPay'), $this->money($open->amount),
					$this->plural((int) $open->n, 'InboxInsightNInvoice').' · '.($nLate ? $langs->transnoentities('InboxInsightLateCount', $nLate) : $langs->transnoentities('InboxInsightInclTax')),
					$nLate ? 'warning' : 'info', $list.'&search_status=1');
				$sum[] = $langs->transnoentities('InboxInsightSumToPay', $this->money($open->amount));
				$this->kpis[25] = array('label' => $langs->transnoentities('InboxInsightKpiToPay'), 'value' => $this->money($open->amount),
					'note' => $nLate ? $langs->transnoentities('InboxInsightLateCount', $nLate) : $this->plural((int) $open->n, 'InboxInsightNInvoice'), 'level' => $nLate ? 'warning' : '');
			}
		}
		if ($this->can($user, 'supplier_order', array(array('fournisseur', 'commande', 'lire'), array('supplier_order', 'lire')))) {
			// Validated, approved, ordered, partly received
			$open = $this->db->getRow("SELECT COUNT(*) as n, SUM(cf.total_ht) as ht FROM ".$p."commande_fournisseur as cf WHERE cf.fk_soc = ".((int) $s)
				." AND cf.entity IN (".getEntity('supplier_order').") AND cf.fk_statut IN (1, 2, 3, 4)");
			if (is_object($open) && (int) $open->n) {
				$rows[] = $this->row($langs->transnoentities('InboxInsightPurchaseOrders'), $this->money($open->ht), $this->plural((int) $open->n, 'InboxInsightNOrder'), 'info',
					DOL_URL_ROOT.'/fourn/commande/list.php?socid='.((int) $s).'&search_status=1,2,3,4');
			}
			// Ordered (3) or partly received (4), and the delivery date is over
			$late = $this->db->getRow("SELECT COUNT(*) as n, MIN(cf.date_livraison) as oldest FROM ".$p."commande_fournisseur as cf WHERE cf.fk_soc = ".((int) $s)
				." AND cf.entity IN (".getEntity('supplier_order').") AND cf.fk_statut IN (3, 4) AND cf.date_livraison IS NOT NULL AND cf.date_livraison < '".$this->db->idate(dol_get_first_hour(dol_now()))."'");
			if (is_object($late) && (int) $late->n) {
				$days = max(1, (int) round((dol_get_first_hour(dol_now()) - $this->db->jdate($late->oldest)) / 86400));
				$rows[] = $this->row($langs->transnoentities('InboxInsightReceptionLate'), $this->plural((int) $late->n, 'InboxInsightNOrder'), $langs->transnoentities('InboxInsightInvoiceLateNote', $days), 'warning',
					DOL_URL_ROOT.'/fourn/commande/list.php?socid='.((int) $s).'&search_status=3,4');
				$this->alerts[] = array('label' => $langs->transnoentities('InboxInsightAlertReception', $days), 'level' => 'warning');
				$sum[] = $langs->transnoentities('InboxInsightSumReceptionLate', (int) $late->n);
			}
		}
		// What we buy most from them
		if ($this->can($user, 'supplier_invoice', array(array('fournisseur', 'facture', 'lire'), array('supplier_invoice', 'lire'))) && $this->can($user, 'product', array(array('produit', 'lire'))) && $this->shown('PRODUCTS')) {
			$since = $this->db->idate(dol_time_plus_duree(dol_now(), -self::TOP_PRODUCTS_MONTHS, 'm'));
			$found = $this->db->getRows("SELECT pd.rowid, pd.ref, pd.label, SUM(d.total_ht) as ht, SUM(d.qty) as qty FROM ".$p."facture_fourn_det as d"
				." INNER JOIN ".$p."facture_fourn as ff ON ff.rowid = d.fk_facture_fourn INNER JOIN ".$p."product as pd ON pd.rowid = d.fk_product"
				." WHERE ff.fk_soc = ".((int) $s)." AND ff.entity IN (".getEntity('supplier_invoice').") AND ff.fk_statut IN (1, 2) AND ff.datef >= '".$since."' AND pd.entity IN (".getEntity('product').")"
				." GROUP BY pd.rowid, pd.ref, pd.label HAVING SUM(d.total_ht) > 0 ORDER BY ht DESC".$this->db->plimit(self::TOP_PRODUCTS));
			if (is_array($found) && $found) {
				$rows[] = $this->row($langs->transnoentities('InboxInsightSecProducts', self::TOP_PRODUCTS_MONTHS), '');
				foreach ($found as $r) {
					$label = (string) ($r->label !== '' && $r->label !== null ? $r->label : $r->ref);
					$rows[] = $this->row(dol_trunc($label, 48), $this->money($r->ht), $r->ref.' · '.$langs->transnoentities('InboxInsightQty', $this->number($r->qty)), '', DOL_URL_ROOT.'/product/card.php?id='.((int) $r->rowid), true);
				}
			}
		}

		return $rows ? $this->section('supplier', $langs->transnoentities('InboxInsightSecSupplier'), implode(' · ', $sum), $rows, array('open' => true)) : null;
	}

	// ---------- Texts ----------

	/**
	 * One section of the block
	 *
	 * @param string                         $id    Id
	 * @param string                         $title Title
	 * @param string                         $sum   One line read when the section is folded
	 * @param array<int,array<string,mixed>> $rows  Lines
	 * @param array<string,mixed>            $more  url, note, open, sumLevel, hero, chart, spark, season, mails, mailsLabel
	 * @return array<string,mixed>
	 */
	protected function section($id, $title, $sum, array $rows, array $more = array())
	{
		return array_filter($more, function ($v) {
			return $v !== null && $v !== '';
		}) + array('id' => (string) $id, 'title' => (string) $title, 'sum' => (string) $sum, 'sumLevel' => '', 'open' => false, 'rows' => $rows);
	}

	/**
	 * One line of a section
	 *
	 * @param string $label Label
	 * @param string $value Value
	 * @param string $note  Detail under the value
	 * @param string $level '', ok, info, warning or danger
	 * @param string $url   Address inside Dolibarr
	 * @param bool   $item  A named thing (ticket, project, product) rather than a figure: its label is the text read
	 * @return array{label:string,value:string,note:string,level:string,url:string,item:bool}
	 */
	protected function row($label, $value, $note = '', $level = '', $url = '', $item = false)
	{
		return array('label' => (string) $label, 'value' => (string) $value, 'note' => (string) $note, 'level' => (string) $level, 'url' => (string) $url, 'item' => (bool) $item);
	}

	/**
	 * A count with its noun, singular or plural: keys <key>1 and <key>N
	 *
	 * @param int    $n   Count
	 * @param string $key Start of the two keys
	 * @return string
	 */
	protected function plural($n, $key)
	{
		global $langs;

		return $langs->transnoentities($key.((int) $n > 1 ? 'N' : '1'), (int) $n);
	}

	/**
	 * Amount in the main currency, without decimals (as the indicators of Inbox)
	 *
	 * @param float|string|null $amount Amount
	 * @return string
	 */
	protected function money($amount)
	{
		global $langs;

		return price((float) $amount, 0, $langs, 1, -1, 0, 'auto');
	}

	/**
	 * Number with two decimals at most, in the language of the user (quantity, percentage)
	 *
	 * @param float|string|null $v Number
	 * @return string
	 */
	protected function number($v)
	{
		global $langs;

		$dec = $langs->transnoentitiesnoconv('SeparatorDecimal');

		return str_replace('.', $dec === 'SeparatorDecimal' || $dec === '' ? ',' : $dec, (string) round((float) $v, 2));
	}

	/**
	 * Short amount for the top of a bar: 842, 1,2 k, 48 k, 1,3 M
	 *
	 * @param float $v Amount
	 * @return string
	 */
	protected function compact($v)
	{
		global $langs;

		$abs = abs($v);
		if ($abs < 1000) {
			return (string) round($v);
		}
		$dec = $langs->transnoentitiesnoconv('SeparatorDecimal');
		$dec = $dec === 'SeparatorDecimal' || $dec === '' ? ',' : $dec;
		$n = $abs >= 1000000 ? $v / 1000000 : $v / 1000;
		$text = abs($n) >= 100 ? (string) round($n) : rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');

		return str_replace('.', $dec, $text).($abs >= 1000000 ? ' M' : ' k');
	}

	/**
	 * How long ago (or in how long, for a date to come), in whole days, months or years
	 *
	 * @param int $ts Date
	 * @return string
	 */
	protected function ago($ts)
	{
		global $langs;

		$days = (int) round((dol_get_first_hour(dol_now()) - dol_get_first_hour($ts)) / 86400);
		if ($days === 0) {
			return $langs->transnoentities('InboxInsightToday');
		}
		if ($days === 1) {
			return $langs->transnoentities('InboxInsightYesterday');
		}
		$n = abs($days);
		$key = $days > 0 ? 'InboxInsightAgo' : 'InboxInsightIn';
		if ($n < 60) {
			return $langs->transnoentities($key.'Days', $n);
		}
		if ($n < 730) {
			return $langs->transnoentities($key.'Months', (int) round($n / 30.44));
		}

		return $langs->transnoentities($key.'Years', (int) floor($n / 365.25));
	}
}
