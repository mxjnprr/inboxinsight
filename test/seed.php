<?php
/* Copyright (C) 2026 Air MKG - GPL v3+
 *
 * Banc de test d'InboxInsight : active les modules et crée des données de test (tiers, factures sur six ans,
 * commandes, expédition, devis, tickets, agenda, projet, contrat, intervention, produits, une boîte d'Inbox et son index de mails). Lancé par test/install.sh dans le
 * conteneur du banc. Refuse toute base qui n'est pas la base de test du banc. Rejouable : ne crée rien deux fois.
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

define('NOSESSION', '1');
define('NOLOGIN', '1');
require '/var/www/html/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';

global $db, $conf, $langs, $user, $dolibarr_main_db_name, $dolibarr_main_db_host;

if ($dolibarr_main_db_name !== 'inboxinsight_test' || $dolibarr_main_db_host !== 'db') {
	fwrite(STDERR, "Refus : ce script ne tourne que sur la base de test du banc (inboxinsight_test).\n");
	exit(1);
}

$user = new User($db);
$user->fetch(0, 'admin');
$user->getrights();
$langs->setDefaultLang('fr_FR');

$p = $db->prefix();
$fail = function ($what) use ($db) {
	fwrite(STDERR, "ERREUR ".$what." : ".$db->lasterror()."\n");
	$db->rollback();
	exit(1);
};
$insert = function ($table, array $values) use ($db, $p, $fail) {
	$cols = array();
	$vals = array();
	foreach ($values as $k => $v) {
		$cols[] = $k;
		$vals[] = $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : "'".$db->escape((string) $v)."'");
	}
	if (!$db->query("INSERT INTO ".$p.$table." (".implode(', ', $cols).") VALUES (".implode(', ', $vals).")")) {
		$fail($table);
	}

	return (int) $db->last_insert_id($p.$table);
};

// ---------- Modules ----------
foreach (array('modSociete', 'modProduct', 'modPropale', 'modCommande', 'modFacture', 'modFournisseur', 'modTicket', 'modCategorie', 'modAgenda', 'modProjet', 'modContrat', 'modFicheinter', 'modExpedition', 'modMargin', 'modInbox', 'modInboxInsight') as $mod) {
	$res = activateModule($mod);
	if (!empty($res['errors'])) {
		fwrite(STDERR, "Activation de ".$mod." : ".implode(' ; ', $res['errors'])."\n");
		exit(1);
	}
}
dolibarr_set_const($db, 'MAIN_INFO_SOCIETE_NOM', 'Atelier de test', 'chaine', 0, '', 1);
dolibarr_set_const($db, 'MAIN_INFO_SOCIETE_COUNTRY', '1:FR:France', 'chaine', 0, '', 1);
dolibarr_set_const($db, 'MAIN_MONNAIE', 'EUR', 'chaine', 0, '', 1);
dolibarr_set_const($db, 'MAIN_LANG_DEFAULT', 'fr_FR', 'chaine', 0, '', 1);
echo "Modules activés\n";

if ($db->getRow("SELECT rowid FROM ".$p."societe WHERE code_client = 'IBI-TEST-A'")) {
	echo "Données de test déjà présentes\n";
	exit(0);
}

// Tout ou rien : un échec ne laisse pas de données à moitié créées
$db->begin();
$now = dol_now();
$year = (int) dol_print_date($now, '%Y');
$ago = function ($days) use ($now) {
	return $now - $days * 86400;
};
$d = function ($ts) use ($db) {
	return $db->idate($ts);
};
$uid = (int) $user->id;

// ---------- Tiers ----------
$socA = $insert('societe', array('nom' => 'Vol Libre des Aravis', 'entity' => 1, 'client' => 1, 'fournisseur' => 0, 'status' => 1, 'code_client' => 'IBI-TEST-A',
	'email' => 'contact@aravis-vol.example', 'datec' => $d(dol_mktime(10, 0, 0, 3, 14, $year - 6)), 'remise_client' => 5, 'outstanding_limit' => 1500, 'fk_user_creat' => $uid, 'tva_intra' => 'FR40123456789',
	'cond_reglement' => (int) (($db->getRow("SELECT rowid FROM ".$p."c_payment_term WHERE code = '30D'"))->rowid ?? 0),
	'mode_reglement' => (int) (($db->getRow("SELECT id FROM ".$p."c_paiement WHERE code = 'VIR'"))->id ?? 0),
	'note_private' => 'Demande toujours une livraison avant le 15 du mois. Passer par Camille pour les relances, pas par la comptabilité.'));
$socB = $insert('societe', array('nom' => 'Tissages du Rhône', 'entity' => 1, 'client' => 0, 'fournisseur' => 1, 'status' => 1, 'code_fournisseur' => 'IBI-TEST-B',
	'email' => 'ventes@tissages-rhone.example', 'datec' => $d(dol_mktime(10, 0, 0, 9, 2, $year - 3)), 'fk_user_creat' => $uid));
$socC = $insert('societe', array('nom' => 'École Parapente du Léman', 'entity' => 1, 'client' => 2, 'fournisseur' => 0, 'status' => 1, 'code_client' => 'IBI-TEST-C',
	'email' => 'info@leman-parapente.example', 'datec' => $d($ago(20)), 'fk_user_creat' => $uid, 'fk_stcomm' => 2, 'fk_prospectlevel' => 'PL_HIGH'));
$contactA = $insert('socpeople', array('fk_soc' => $socA, 'entity' => 1, 'lastname' => 'Favre', 'firstname' => 'Camille', 'email' => 'camille.favre@aravis-vol.example',
	'poste' => 'Responsable des achats', 'statut' => 1, 'datec' => $d($ago(900)), 'fk_user_creat' => $uid));
$insert('societe_commerciaux', array('fk_soc' => $socA, 'fk_user' => $uid));
$cat = $insert('categorie', array('label' => 'École de parapente', 'type' => 2, 'entity' => 1, 'visible' => 1, 'fk_parent' => 0));
$insert('categorie_societe', array('fk_categorie' => $cat, 'fk_soc' => $socA));

// ---------- Produits ----------
$products = array();
foreach (array(array('SEL-CONF', 'Sellette Confort taille M', 890), array('SEC-LIGHT', 'Parachute de secours léger', 540), array('SAC-80', 'Sac de portage 80 L', 95)) as $x) {
	$products[] = array($insert('product', array('ref' => $x[0], 'label' => $x[1], 'entity' => 1, 'price' => $x[2], 'price_ttc' => $x[2] * 1.2, 'tosell' => 1, 'tobuy' => 1, 'fk_product_type' => 0,
		'datec' => $d($ago(1500)), 'fk_user_author' => $uid)), $x[2]);
}

// ---------- Factures clients : six années, l'année en cours en hausse ----------
$bankType = (int) (($db->getRow("SELECT id FROM ".$p."c_paiement WHERE code = 'VIR'"))->id ?? 0);
$num = 0;
$invoice = function ($ts, $ht, $paidAfter, $type = 0, $dueDays = 30) use ($insert, $d, $socA, $uid, $products, &$num, $bankType, $now) {
	$num++;
	$ttc = round($ht * 1.2, 2);
	$paid = $paidAfter !== null && $ts + $paidAfter * 86400 <= $now;
	$id = $insert('facture', array('ref' => sprintf('FA%s-%04d', date('ym', $ts), $num), 'entity' => 1, 'fk_soc' => $socA, 'type' => $type, 'datec' => $d($ts), 'datef' => $d($ts),
		'date_valid' => $d($ts), 'date_lim_reglement' => $d($ts + $dueDays * 86400), 'fk_statut' => $paid ? 2 : 1, 'paye' => $paid ? 1 : 0, 'total_ht' => $ht, 'total_tva' => round($ttc - $ht, 2),
		'total_ttc' => $ttc, 'fk_user_author' => $uid, 'fk_user_valid' => $uid));
	// Lignes : le premier produit pèse le plus
	$left = $ht;
	foreach ($products as $i => $pr) {
		$part = $i === count($products) - 1 ? $left : round($ht * ($i === 0 ? 0.6 : 0.3), 2);
		$left -= $part;
		$insert('facturedet', array('fk_facture' => $id, 'fk_product' => $pr[0], 'description' => 'Ligne de test', 'qty' => round($part / $pr[1], 2), 'subprice' => $pr[1], 'tva_tx' => 20,
			'total_ht' => $part, 'total_tva' => round($part * 0.2, 2), 'total_ttc' => round($part * 1.2, 2), 'product_type' => 0, 'rang' => $i + 1, 'buy_price_ht' => round($pr[1] * 0.62, 2)));
	}
	if ($paid && $type !== 2) {
		$pay = $insert('paiement', array('entity' => 1, 'datec' => $d($ts + $paidAfter * 86400), 'datep' => $d($ts + $paidAfter * 86400), 'amount' => $ttc, 'fk_paiement' => $bankType, 'fk_user_creat' => $uid));
		$insert('paiement_facture', array('fk_paiement' => $pay, 'fk_facture' => $id, 'amount' => $ttc));
	}

	return $id;
};
$plan = array(5 => array(2400, 1800), 4 => array(5200, 3100, 2700), 3 => array(8200, 6400, 4900, 3000), 2 => array(7100, 5200, 3300), 1 => array(9800, 7400, 6100, 4200));
foreach ($plan as $back => $amounts) {
	foreach ($amounts as $i => $ht) {
		$invoice(dol_mktime(10, 0, 0, 2 + $i * 3, 12, $year - $back), $ht, 48);
	}
}
// Année en cours : payées avec retard, une impayée en retard, une ouverte non échue, un avoir
$month = (int) dol_print_date($now, '%m');
$invoice(dol_mktime(10, 0, 0, 1, 20, $year), 8900, 52);
$invoice(dol_mktime(10, 0, 0, max(1, min(3, $month - 1)), 5, $year), 6200, 55);
$invoice($ago(170), 9400, 47);
$invoice($ago(120), 7300, 51);
$invoice($ago(75), 1250, null);
$invoice($ago(12), 3600, null);
$invoice($ago(110), -480, 0, 2);

// D'autres clients, pour le rang : un plus gros, deux plus petits sur 12 mois
foreach (array(array('Parapente Mont-Blanc', 61000), array('Club des Bauges', 9000), array('Air Chartreuse', 2500)) as $i => $x) {
	$other = $insert('societe', array('nom' => $x[0], 'entity' => 1, 'client' => 1, 'fournisseur' => 0, 'status' => 1, 'code_client' => 'IBI-TEST-X'.$i, 'datec' => $d($ago(800)), 'fk_user_creat' => $uid));
	$insert('facture', array('ref' => 'FA-AUTRE-'.$i, 'entity' => 1, 'fk_soc' => $other, 'type' => 0, 'datec' => $d($ago(90)), 'datef' => $d($ago(90)), 'date_valid' => $d($ago(90)), 'date_lim_reglement' => $d($ago(60)),
		'fk_statut' => 2, 'paye' => 1, 'total_ht' => $x[1], 'total_tva' => $x[1] * 0.2, 'total_ttc' => $x[1] * 1.2, 'fk_user_author' => $uid, 'fk_user_valid' => $uid));
}

// ---------- Commandes, devis, tickets ----------
foreach (array(array(700, 4100, 3), array(380, 6900, 3), array(150, 7300, 3), array(21, 5200, 2), array(6, 2890, 1)) as $i => $x) {
	$insert('commande', array('ref' => sprintf('CO%s-%04d', date('ym', $ago($x[0])), $i + 1), 'entity' => 1, 'fk_soc' => $socA, 'date_creation' => $d($ago($x[0])), 'date_commande' => $d($ago($x[0])), 'date_livraison' => $d($ago($x[0] - 14)),
		'fk_statut' => $x[2], 'total_ht' => $x[1], 'total_tva' => $x[1] * 0.2, 'total_ttc' => $x[1] * 1.2, 'fk_user_author' => $uid));
}
foreach (array(array(600, 4100, 4), array(400, 6900, 2), array(300, 3200, 3), array(160, 7300, 2), array(9, 4450, 1)) as $i => $x) {
	$insert('propal', array('ref' => sprintf('PR%s-%04d', date('ym', $ago($x[0])), $i + 1), 'entity' => 1, 'fk_soc' => $socA, 'datec' => $d($ago($x[0])), 'datep' => $d($ago($x[0])),
		'fin_validite' => $d($ago($x[0] - 15)), 'fk_statut' => $x[2], 'total_ht' => $x[1], 'total_tva' => $x[1] * 0.2, 'total_ttc' => $x[1] * 1.2, 'fk_user_author' => $uid));
}
foreach (array(array(420, 8, 'Couture de la ventrale'), array(90, 8, 'Taille de sellette à échanger'), array(4, 2, 'Boucle automatique dure à fermer')) as $i => $x) {
	$insert('ticket', array('ref' => sprintf('TS%s-%04d', date('ym', $ago($x[0])), $i + 1), 'track_id' => substr(md5('ibi'.$i), 0, 16), 'entity' => 1, 'fk_soc' => $socA, 'subject' => $x[2],
		'message' => 'Ticket de test', 'fk_statut' => $x[1], 'datec' => $d($ago($x[0])), 'fk_user_create' => $uid));
}

// ---------- Expédition, avoir à utiliser, agenda, projet, contrat, intervention ----------
$insert('expedition', array('ref' => 'SH-TEST-0001', 'entity' => 1, 'fk_soc' => $socA, 'date_creation' => $d($ago(18)), 'date_valid' => $d($ago(18)), 'date_expedition' => $d($ago(17)),
	'tracking_number' => '6A12345678901', 'fk_statut' => 1, 'fk_user_author' => $uid));
$insert('societe_remise_except', array('entity' => 1, 'fk_soc' => $socA, 'discount_type' => 0, 'datec' => $d($ago(110)), 'amount_ht' => 480, 'amount_tva' => 96, 'amount_ttc' => 576, 'tva_tx' => 20,
	'fk_user' => $uid, 'description' => 'Avoir de test'));
$actionType = function ($code) use ($db, $p) {
	return (int) (($db->getRow("SELECT id FROM ".$p."c_actioncomm WHERE code = '".$db->escape($code)."'"))->id ?? 0);
};
foreach (array(array(-6, 'AC_RDV', 'Visite de l\'atelier et essais'), array(33, 'AC_TEL', 'Point sur la commande de sellettes'), array(2, 'AC_OTH_AUTO', 'Facture validée (automatique, jamais montré)')) as $x) {
	$insert('actioncomm', array('ref' => 'IBI-'.abs($x[0]), 'entity' => 1, 'datep' => $d($ago($x[0])), 'datep2' => $d($ago($x[0]) + 3600), 'fk_action' => $actionType($x[1]), 'code' => $x[1], 'label' => $x[2], 'datec' => $d($now),
		'fk_user_author' => $uid, 'fk_user_action' => $uid, 'fk_soc' => $socA, 'percent' => -1));
}
$lead = (int) (($db->getRow("SELECT rowid FROM ".$p."c_lead_status WHERE code = 'PROPO'"))->rowid ?? 0);
$insert('projet', array('ref' => 'PJ-TEST-0001', 'entity' => 1, 'fk_soc' => $socA, 'title' => 'Équipement de la nouvelle école de Thônes', 'datec' => $d($ago(45)), 'dateo' => $d($ago(45)), 'fk_statut' => 1,
	'public' => 1, 'usage_opportunity' => 1, 'fk_opp_status' => $lead, 'opp_amount' => 18500, 'opp_percent' => 40, 'fk_user_creat' => $uid));
$contract = $insert('contrat', array('ref' => 'CT-TEST-0001', 'entity' => 1, 'fk_soc' => $socA, 'datec' => $d($ago(300)), 'date_contrat' => $d($ago(300)), 'statut' => 1, 'fk_commercial_signature' => $uid,
	'fk_commercial_suivi' => $uid, 'fk_user_author' => $uid));
foreach (array(array('Révision annuelle des sellettes', -65), array('Contrôle des secours (échu)', 12)) as $x) {
	$insert('contratdet', array('fk_contrat' => $contract, 'statut' => 4, 'description' => $x[0], 'date_ouverture' => $d($ago(300)), 'date_fin_validite' => $d($ago($x[1])), 'qty' => 1, 'subprice' => 400,
		'total_ht' => 400, 'total_tva' => 80, 'total_ttc' => 480, 'tva_tx' => 20, 'fk_user_author' => $uid));
}
$insert('fichinter', array('ref' => 'FI-TEST-0001', 'entity' => 1, 'fk_soc' => $socA, 'datec' => $d($ago(70)), 'date_valid' => $d($ago(70)), 'dateo' => $d($ago(70)), 'fk_statut' => 1,
	'description' => 'Réglage des sellettes sur place', 'fk_user_author' => $uid));

// ---------- Fournisseur ----------
foreach (array(array(500, 3200, 1), array(250, 4100, 1), array(60, 2750, 0), array(15, 1980, 0)) as $i => $x) {
	$ttc = $x[1] * 1.2;
	$insert('facture_fourn', array('ref' => sprintf('SI%s-%04d', date('ym', $ago($x[0])), $i + 1), 'ref_supplier' => 'TR-'.(1000 + $i), 'entity' => 1, 'fk_soc' => $socB, 'type' => 0, 'datec' => $d($ago($x[0])),
		'datef' => $d($ago($x[0])), 'date_lim_reglement' => $d($ago($x[0] - 30)), 'fk_statut' => $x[2] ? 2 : 1, 'paye' => $x[2], 'total_ht' => $x[1], 'total_tva' => $ttc - $x[1], 'total_ttc' => $ttc,
		'fk_user_author' => $uid));
	$insert('facture_fourn_det', array('fk_facture_fourn' => (int) $db->last_insert_id($p.'facture_fourn'), 'fk_product' => $products[2][0], 'description' => 'Tissu de test', 'qty' => round($x[1] / 40), 'pu_ht' => 40,
		'tva_tx' => 20, 'total_ht' => $x[1], 'tva' => $x[1] * 0.2, 'total_ttc' => $ttc, 'product_type' => 0));
}
$insert('commande_fournisseur', array('ref' => 'CF-TEST-0001', 'entity' => 1, 'fk_soc' => $socB, 'date_creation' => $d($ago(10)), 'date_commande' => $d($ago(9)), 'date_livraison' => $d($ago(3)), 'fk_statut' => 3, 'source' => 0,
	'total_ht' => 2600, 'total_tva' => 520, 'total_ttc' => 3120, 'fk_user_author' => $uid));

// ---------- Boîte d'Inbox et index de mails (aucun serveur de mail : l'index seul) ----------
$acc = $insert('inbox_account', array('entity' => 1, 'ref' => 'contact-test', 'email' => 'contact@atelier-test.example', 'label' => 'Contact (test)', 'type' => 'shared', 'status' => 1,
	'date_creation' => $d($now), 'fk_user_creat' => $uid));
$insert('inbox_account_access', array('fk_account' => $acc, 'fk_user' => $uid, 'fk_usergroup' => 0, 'level' => 'manage', 'date_creation' => $d($now), 'fk_user_creat' => $uid));
$folders = array();
foreach (array('INBOX' => 'inbox', 'Sent' => 'sent', 'Junk' => 'junk', 'Archives' => null) as $path => $role) {
	$folders[$path] = $insert('inbox_folder', array('fk_account' => $acc, 'path' => $path, 'name' => $path, 'role' => $role, 'selectable' => 1, 'subscribed' => 1, 'first_sync_done' => 1, 'status' => 1));
}
$seq = 0;
$mail = function ($folder, $days, $from, $fromName, $to, $subject, $soc, $contact = null, $msgid = null) use ($insert, $d, $ago, $acc, $folders, &$seq, $now) {
	$seq++;
	$ts = (int) ($ago($days) - 3600);
	$id = $insert('inbox_mail', array('fk_account' => $acc, 'fk_folder' => $folders[$folder], 'remote_id' => (string) $seq, 'sort_key' => $ts, 'message_id' => $msgid ?: '<ibi-'.$seq.'@test.example>',
		'date_mail' => $d($ts), 'date_received' => $d($ts), 'from_email' => $from, 'from_name' => $fromName, 'to_text' => $to, 'subject' => $subject, 'snippet' => 'Mail de test', 'size' => 2048,
		'seen' => 1, 'fk_soc' => $soc, 'fk_socpeople' => $contact, 'date_index' => $d($now), 'thread_key' => substr(md5('ibi'.preg_replace('/^Re: /', '', $subject).(string) $soc), 0, 32)));
	$insert('inbox_mail_address', array('fk_mail' => $id, 'type' => 'from', 'email' => $from, 'name' => $fromName));
	$insert('inbox_mail_address', array('fk_mail' => $id, 'type' => 'to', 'email' => $to, 'name' => ''));

	return $id;
};
$us = 'contact@atelier-test.example';
$camille = 'camille.favre@aravis-vol.example';
foreach (array(410 => 'Demande de tarifs écoles', 300 => 'Commande de sellettes pour la saison', 150 => 'Délai de livraison ?', 40 => 'Facture de septembre', 9 => 'Devis pour dix sellettes') as $days => $subject) {
	$mail('INBOX', $days, $camille, 'Camille Favre', $us, $subject, $socA, $contactA);
}
// Le même mail classé dans deux dossiers : compté une fois
$mail('Archives', 9, $camille, 'Camille Favre', $us, 'Devis pour dix sellettes', $socA, $contactA, '<ibi-5@test.example>');
foreach (array('409.8' => 'Re: Demande de tarifs écoles', '149.5' => 'Re: Délai de livraison ?', '8.9' => 'Re: Devis pour dix sellettes') as $days => $subject) {
	$mail('Sent', (float) $days, $us, 'Atelier de test', $camille, $subject, $socA, $contactA);
}
// Une seconde personne du même tiers, et un mail de notre part qui n'a pas pu lui être remis
$mail('INBOX', 60, 'compta@aravis-vol.example', 'Comptabilité Aravis', $us, 'Relevé de compte', $socA);
$insert('inbox_bounce', array('entity' => 1, 'message_id' => '<ibi-rebond@test.example>', 'report_id' => '<ibi-rapport@test.example>', 'fk_account' => $acc, 'recipient' => $camille, 'action' => 'failed',
	'status' => '5.2.2', 'diagnostic' => 'Mailbox full', 'date_report' => $d($ago(200)), 'date_creation' => $d($ago(200))));
$mail('Junk', 30, $camille, 'Camille Favre', $us, 'Indésirable : jamais compté', $socA, $contactA);
$idCustomer = $mail('INBOX', 0.05, $camille, 'Camille Favre', $us, 'Boucle automatique dure à fermer', $socA, $contactA);
$idSupplier = $mail('INBOX', 1, 'ventes@tissages-rhone.example', 'Tissages du Rhône', $us, 'Confirmation de votre commande de tissu', $socB);
$idProspect = $mail('INBOX', 2, 'info@leman-parapente.example', 'École Parapente du Léman', $us, 'Premier contact', $socC);
$mail('INBOX', 25, 'paul.durand@particulier.example', 'Paul Durand', $us, 'Question sur une sellette', null);
$idUnknown = $mail('INBOX', 3, 'paul.durand@particulier.example', 'Paul Durand', $us, 'Re: Question sur une sellette', null);
$idSent = $mail('Sent', 0, $us, 'Atelier de test', $camille, 'Re: Boucle automatique dure à fermer', $socA, $contactA);
// Qui s'en occupe : deux mails du client affectés, et notre réponse précédente envoyée par Inbox
foreach (array('<ibi-5@test.example>', '<ibi-4@test.example>') as $msgid) {
	$ref = $insert('inbox_mailref', array('entity' => 1, 'message_id' => $msgid, 'date_creation' => $d($now)));
	$insert('inbox_mail_assign', array('entity' => 1, 'fk_mailref' => $ref, 'fk_user' => $uid, 'date_assign' => $d($now)));
}
$lastSent = $db->getRow("SELECT message_id FROM ".$p."inbox_mail WHERE subject = 'Re: Devis pour dix sellettes'");
$insert('inbox_outbox', array('entity' => 1, 'fk_user' => $uid, 'fk_account' => $acc, 'message_id' => (string) $lastSent->message_id, 'subject' => 'Re: Devis pour dix sellettes', 'date_send' => $d($ago(8)),
	'status' => 1, 'date_creation' => $d($ago(8)), 'date_sent' => $d($ago(8))));
// Sans serveur de mail, Inbox ne peut pas lire le corps d'un mail seul ; une conversation de deux mails s'ouvre
// (l'index suffit) et charge le panneau : les mails de test ouverts dans le navigateur sont donc par paires
$pairs = array('ibi-thread-client' => array($idCustomer, $idSent), 'ibi-thread-inconnu' => array($idUnknown, $idUnknown - 1));
foreach ($pairs as $key => $ids) {
	$db->query("UPDATE ".$p."inbox_mail SET thread_key = '".$db->escape(substr(md5($key), 0, 32))."' WHERE rowid IN (".implode(', ', array_map('intval', $ids)).")");
}
$db->query("UPDATE ".$p."inbox_folder as f SET f.total = (SELECT COUNT(*) FROM ".$p."inbox_mail as m WHERE m.fk_folder = f.rowid), f.indexed = (SELECT COUNT(*) FROM ".$p."inbox_mail as m2 WHERE m2.fk_folder = f.rowid)");

// ---------- Un utilisateur sans droit sur les factures : le bloc ne doit montrer ni chiffre d'affaires ni impayés ----------
$support = new User($db);
$support->login = 'support';
$support->lastname = 'Support';
$support->firstname = 'Sam';
$support->email = 'support@atelier-test.example';
$support->entity = 1;
if ($support->create($user) <= 0) {
	$fail('utilisateur support');
}
$support->setPassword($user, 'inboxinsight-test', 0, 0, 1);
$insert('inbox_account_access', array('fk_account' => $acc, 'fk_user' => (int) $support->id, 'fk_usergroup' => 0, 'level' => 'read', 'date_creation' => $d($now), 'fk_user_creat' => $uid));
foreach (array(array('societe', 'lire', null), array('societe', 'client', 'voir'), array('societe', 'contact', 'lire'), array('inbox', 'webmail', 'use'), array('ticket', 'read', null)) as $r) {
	$row = $db->getRow("SELECT id FROM ".$p."rights_def WHERE module = '".$db->escape($r[0])."' AND perms = '".$db->escape($r[1])."' AND ".($r[2] === null ? "(subperms IS NULL OR subperms = '')" : "subperms = '".$db->escape($r[2])."'")
		." AND entity = 1");
	if (!is_object($row) || $support->addrights((int) $row->id) < 0) {
		fwrite(STDERR, "Droit introuvable : ".implode('/', array_filter($r))."\n");
		exit(1);
	}
}

$db->commit();
echo "Données de test créées : mails client=".$idCustomer." fournisseur=".$idSupplier." prospect=".$idProspect." inconnu=".$idUnknown." envoyé=".$idSent."\n";
echo "Tiers : client=".$socA." fournisseur=".$socB." prospect=".$socC." ; contact=".$contactA."\n";
