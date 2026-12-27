<?php
/**
 * The member's own membership card on their phone. Saved to the home screen it opens like an app,
 * and a small service worker keeps the last copy so it still opens without a connection.
 *
 * Variables from BCP_Cards::phone_card(): $card, $u, $state ('ok' | 'replaced' | 'invalid'),
 * $m (membership + identity, when ok), $fr, $code.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$t = function ( $en, $fr_text ) use ( $fr ) {
	return $fr ? $fr_text : $en;
};
$e      = function ( $s ) { echo esc_html( $s ); };
$home   = home_url( '/' );
$here   = add_query_arg( 'bcpcard', $code, $home );
$other  = add_query_arg( 'lang', $fr ? 'en' : 'fr', $here );
$status = $m ? $m['status'] : '';
$tones  = array(
	'current'  => array( 'ok', '✓', $t( 'Current registered participant', 'Participant inscrit en règle' ) ),
	'expired'  => array( 'warn', '!', $t( 'Membership expired', 'Adhésion expirée' ) ),
	'pending'  => array( 'warn', '…', $t( 'Membership pending approval', 'Adhésion en attente d’approbation' ) ),
	'inactive' => array( 'bad', '✕', $t( 'Not an active registered participant', 'Participant inscrit inactif' ) ),
);
$tone   = isset( $tones[ $status ] ) ? $tones[ $status ] : $tones['inactive'];
$logo   = 'data:image/png;base64,' . base64_encode( (string) file_get_contents( BCP_DIR . 'assets/img/icon.png' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
// The member's PTSO and its provincial or territorial flag, shown beside Boxing Canada as an equal partner.
$prov      = $m && ! empty( $m['province'] ) ? $m['province'] : '';
$ptso_name = isset( BCP_Cards::CARD_PTSO[ $prov ] ) ? BCP_Cards::CARD_PTSO[ $prov ] : '';
$flag_file = $ptso_name && preg_match( '/^[A-Z]{2}$/', $prov ) ? BCP_DIR . 'assets/img/flags/' . $prov . '.png' : '';
$flag      = $flag_file && is_readable( $flag_file ) ? 'data:image/png;base64,' . base64_encode( (string) file_get_contents( $flag_file ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
$qr_js  = (string) file_get_contents( BCP_DIR . 'assets/js/vendor/qrcode.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
$fields = array();
if ( $m ) {
	$fields = array_filter( array(
		$t( 'Participant #', 'No de participant' ) => $m['membershipId'],
		$t( 'Province', 'Province' )     => $m['provinceName'],
		$t( 'Club', 'Club' )             => $m['club'],
	), 'strlen' );
}
?><!DOCTYPE html>
<html lang="<?php echo $fr ? 'fr' : 'en'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#C8102E">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="<?php $e( $t( 'BC Card', 'Carte BC' ) ); ?>">
<title><?php $e( $t( 'My participant card', 'Ma carte de participant' ) ); ?> · <?php $e( $t( 'Boxing Canada', 'Boxe Canada' ) ); ?></title>
<?php if ( 'invalid' !== $state ) : ?>
<link rel="manifest" href="<?php echo esc_url( add_query_arg( array( 'bcpcard_manifest' => $code, 'lang' => $fr ? 'fr' : 'en' ), $home ) ); ?>">
<?php endif; ?>
<link rel="apple-touch-icon" href="<?php echo esc_url( BCP_URL . 'assets/img/card-app-192.png' ); ?>">
<link rel="icon" href="<?php echo esc_url( BCP_URL . 'assets/img/icon.png' ); ?>">
<style>
:root { --ink:#1B1F27; --muted:#5A5F6B; --line:#E1E3E8; --maple:#C8102E; }
* { box-sizing:border-box; }
html, body { margin:0; }
body { font-family:system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color:var(--ink); background:#F5F6F8; padding:env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left); -webkit-text-size-adjust:100%; }
.wrap { max-width:440px; margin:0 auto; padding:14px 14px 28px; }
.card { background:#fff; border-radius:18px; overflow:hidden; box-shadow:0 6px 24px rgba(27,31,39,.14); }
.band { display:flex; align-items:center; gap:12px; background:var(--maple); color:#fff; padding:12px 14px; border-bottom:4px solid var(--ink); }
.band img { width:54px; height:54px; border-radius:10px; background:#fff; padding:3px; }
.band .t1 { font-weight:800; letter-spacing:.06em; text-transform:uppercase; font-size:15px; }
.band .t2 { font-size:13px; opacity:.92; margin-top:2px; }
.band2 { display:grid; grid-template-columns:1fr 1fr; color:#fff; border-bottom:0; }
.band2 > div { display:flex; flex-direction:column; align-items:center; justify-content:flex-start; text-align:center; gap:6px; padding:12px 8px 10px; }
.band2 .bc { background:var(--maple); }
.band2 .pt { background:var(--ink); }
.band2 .em { height:54px; display:flex; align-items:center; }
.band2 .bc img { width:54px; height:54px; border-radius:10px; background:#fff; padding:3px; }
.band2 .pt img { height:50px; width:auto; border:2px solid #fff; }
.band2 .t1 { font-weight:800; letter-spacing:.05em; text-transform:uppercase; font-size:13px; line-height:1.2; }
.band2 .t2 { font-size:11px; opacity:.9; text-transform:uppercase; letter-spacing:.05em; }
.body { padding:16px 16px 18px; }
.name { font-size:26px; font-weight:800; line-height:1.15; overflow-wrap:anywhere; }
.type { margin-top:4px; font-size:16px; font-weight:600; color:var(--maple); }
dl { margin:12px 0 0; display:grid; grid-template-columns:auto 1fr; gap:6px 14px; font-size:15px; }
dt { color:var(--muted); }
dd { margin:0; font-weight:700; overflow-wrap:anywhere; }
dd.num { font-variant-numeric:tabular-nums; letter-spacing:.03em; font-size:17px; }
.qr { margin:16px auto 0; width:min(100%, 260px); aspect-ratio:1; background:#fff; }
.qr svg { display:block; width:100%; height:100%; }
.qrnote { text-align:center; font-size:13px; color:var(--muted); margin-top:6px; }
.status { display:flex; align-items:center; gap:12px; margin-top:14px; border-radius:14px; padding:14px 16px; border:2px solid; }
.status .i { font-size:30px; font-weight:800; line-height:1; }
.status .l { font-size:18px; font-weight:800; }
.status .s { font-size:14px; margin-top:2px; }
.ok { color:#1C7548; background:#E6F4EA; border-color:#1C7548; }
.warn { color:#9A5B00; background:#FFF4E0; border-color:#9A5B00; }
.bad { color:#8A1020; background:#FDECEE; border-color:#8A1020; }
.updated { text-align:center; font-size:13px; color:var(--muted); margin:10px 0 0; }
.updated b { color:#9A5B00; }
.box { background:#fff; border:1px solid var(--line); border-radius:14px; padding:14px 16px; margin-top:16px; font-size:15px; line-height:1.5; }
.box h2 { margin:0 0 6px; font-size:16px; }
.box ol { margin:6px 0 0; padding-left:1.3em; }
.box li { margin:3px 0; }
.btn { display:inline-block; margin-top:8px; background:var(--maple); color:#fff; border:0; border-radius:10px; padding:12px 18px; font:inherit; font-weight:700; cursor:pointer; }
.share { display:inline-block; vertical-align:-3px; width:18px; height:18px; }
.box h3 { margin:14px 0 6px; font-size:15px; }
.kv { display:grid; grid-template-columns:auto 1fr; gap:8px 14px; margin:0; font-size:15px; align-items:baseline; }
.kv dt { color:var(--muted); }
.kv dd { margin:0; font-weight:700; }
.chip { display:inline-block; margin:0 6px 4px 0; padding:3px 10px; border-radius:999px; background:#FDECEE; color:#8A1020; font-weight:700; font-size:14px; }
.muted { color:var(--muted); font-weight:400; }
.hist { width:100%; border-collapse:collapse; font-size:14px; }
.hist th { text-align:left; color:var(--muted); font-weight:600; border-bottom:1px solid var(--line); padding:4px 6px 4px 0; }
.hist td { border-bottom:1px solid var(--line); padding:6px 6px 6px 0; vertical-align:top; }
.hist td.yr { font-weight:700; font-variant-numeric:tabular-nums; }
.box details { margin-top:10px; }
.box summary { cursor:pointer; font-weight:600; color:#1D4E89; }
.foot { margin-top:18px; text-align:center; font-size:14px; }
.foot a { display:inline-flex; align-items:center; min-height:40px; padding:4px 14px; border:1px solid #AAB4C2; border-radius:6px; background:#fff; color:#172031; font-weight:600; text-decoration:none; margin:0 4px; }
[hidden] { display:none !important; }
</style>
</head>
<body>
<div class="wrap">
<?php if ( 'ok' === $state ) : ?>
	<div class="card" role="img" aria-label="<?php echo esc_attr( $t( 'Boxing Canada participant card: ', 'Carte de participant Boxe Canada : ' ) . $m['firstName'] . ' ' . $m['lastName'] ); ?>">
		<?php if ( $flag ) : ?>
		<div class="band2">
			<div class="bc"><div class="em"><img src="<?php echo esc_attr( $logo ); ?>" alt=""></div><div class="t1"><?php $e( 'QC' === $prov ? 'Boxe Canada' : 'Boxing Canada' ); ?></div></div>
			<div class="pt"><div class="em"><img src="<?php echo esc_attr( $flag ); ?>" alt="<?php echo esc_attr( $t( 'Flag of ', 'Drapeau : ' ) . $m['provinceName'] ); ?>"></div><div class="t1"><?php $e( $ptso_name ); ?></div></div>
		</div>
		<?php else : ?>
		<div class="band">
			<img src="<?php echo esc_attr( $logo ); ?>" alt="">
			<div><div class="t1"><?php $e( $t( 'Boxing Canada', 'Boxe Canada' ) ); ?></div><div class="t2"><?php $e( $t( 'Participant card', 'Carte de participant' ) ); ?></div></div>
		</div>
		<?php endif; ?>
		<div class="body">
			<div class="name"><?php $e( $m['firstName'] . ' ' . $m['lastName'] ); ?></div>
			<div class="type"><?php $e( $m['membershipType'] ); ?></div>
			<dl>
				<?php foreach ( $fields as $k => $v ) : ?>
					<dt><?php $e( $k ); ?></dt><dd<?php echo $v === $m['membershipId'] ? ' class="num"' : ''; ?>><?php $e( $v ); ?></dd>
				<?php endforeach; ?>
			</dl>
			<div class="qr" id="qr" data-text="<?php echo esc_attr( BCP_Cards::card_url( $card['token'] ) ); ?>"></div>
			<div class="qrnote"><?php $e( $t( 'Show this code to be scanned at events and check-ins.', 'Présentez ce code pour être numérisé aux événements et à l’accueil.' ) ); ?></div>
		</div>
	</div>

	<div class="status <?php echo esc_attr( $tone[0] ); ?>" id="status" role="status" data-expires="<?php echo esc_attr( (string) $m['expiresOn'] ); ?>" data-current="<?php echo $m['current'] ? '1' : '0'; ?>">
		<div class="i" aria-hidden="true"><?php $e( $tone[1] ); ?></div>
		<div><div class="l"><?php $e( $tone[2] ); ?></div>
		<?php if ( ! empty( $m['expiresOn'] ) ) : ?><div class="s" id="validity"><?php $e( ( $m['current'] ? $t( 'Valid until ', 'Valide jusqu’au ' ) : $t( 'Expired ', 'Expirée le ' ) ) . wp_date( $fr ? 'j F Y' : 'F j, Y', strtotime( $m['expiresOn'] . ' 12:00' ) ) ); ?></div><?php endif; ?></div>
	</div>
	<p class="updated" id="updated" data-at="<?php echo esc_attr( gmdate( 'c' ) ); ?>"></p>

	<div class="box mem">
		<h2><?php $e( $t( 'My membership', 'Mon adhésion' ) ); ?></h2>
		<dl class="kv">
			<dt><?php $e( $t( 'Expires', 'Expire le' ) ); ?></dt>
			<dd><?php echo ! empty( $m['expiresOn'] ) ? esc_html( wp_date( $fr ? 'j F Y' : 'F j, Y', strtotime( $m['expiresOn'] . ' 12:00' ) ) ) : '<span class="muted">' . esc_html( $t( 'Not on record', 'Non indiqué' ) ) . '</span>'; ?></dd>
			<dt><?php $e( $t( 'Categories', 'Catégories' ) ); ?></dt>
			<dd><?php foreach ( (array) $m['membershipTypes'] as $ty ) : ?><span class="chip"><?php $e( $ty ); ?></span><?php endforeach; ?></dd>
		</dl>
		<h3><?php $e( $t( 'Membership history', 'Historique des adhésions' ) ); ?></h3>
		<?php if ( $history ) : ?>
		<table class="hist">
			<thead><tr><th><?php $e( $t( 'Season', 'Saison' ) ); ?></th><th><?php $e( $t( 'Categories', 'Catégories' ) ); ?></th><th><?php $e( $t( 'Prov.', 'Prov.' ) ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $history as $h ) : ?>
				<tr><td class="yr"><?php $e( $h['year'] ); ?></td><td><?php $e( $h['types'] ? implode( ' + ', $h['types'] ) : '—' ); ?></td><td><?php $e( $h['province'] ? $h['province'] : '—' ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php else : ?>
		<p class="muted"><?php $e( $t( 'No earlier seasons on record yet.', 'Aucune saison antérieure enregistrée pour l’instant.' ) ); ?></p>
		<?php endif; ?>
	</div>

	<div class="box" id="install" hidden>
		<h2><?php $e( $t( 'Keep your card on your phone', 'Gardez votre carte sur votre téléphone' ) ); ?></h2>
		<p><?php $e( $t( 'Add it to your home screen: it opens like an app, even without a connection.', 'Ajoutez-la à votre écran d’accueil : elle s’ouvre comme une application, même sans connexion.' ) ); ?></p>
		<div id="i-android-btn" hidden><button type="button" class="btn" id="i-btn"><?php $e( $t( 'Add to home screen', 'Ajouter à l’écran d’accueil' ) ); ?></button></div>
		<section id="i-android" class="how">
			<h3><?php $e( $t( 'Android phone', 'Téléphone Android' ) ); ?></h3>
			<p class="muted"><?php $e( $t( 'In Chrome:', 'Dans Chrome :' ) ); ?></p>
			<ol>
				<li><?php $e( $t( 'Tap the menu ⋮ at the top right.', 'Touchez le menu ⋮ en haut à droite.' ) ); ?></li>
				<li><?php $e( $t( 'Tap “Add to home screen”. (It may say “Install app”.)', 'Touchez « Ajouter à l’écran d’accueil ». (Il peut être écrit « Installer l’application ».)' ) ); ?></li>
				<li><?php $e( $t( 'Tap “Install” or “Add”, then “Add” again if asked to place it.', 'Touchez « Installer » ou « Ajouter », puis encore « Ajouter » s’il faut choisir l’emplacement.' ) ); ?></li>
			</ol>
			<p class="muted"><?php $e( $t( 'In Samsung Internet: tap the menu ☰ at the bottom, then “Add page to”, then “Home screen”.', 'Dans Samsung Internet : touchez le menu ☰ en bas, puis « Ajouter la page à », puis « Écran d’accueil ».' ) ); ?></p>
			<p class="muted"><?php $e( $t( 'The card then appears on your home screen as “BC Card”, with the Boxing Canada logo.', 'La carte apparaît ensuite sur votre écran d’accueil sous le nom « Carte BC », avec le logo de Boxe Canada.' ) ); ?></p>
		</section>
		<section id="i-ios" class="how">
			<h3><?php $e( $t( 'iPhone or iPad', 'iPhone ou iPad' ) ); ?></h3>
			<ol>
				<li><?php $e( $t( 'Tap Share', 'Touchez Partager' ) ); ?> <svg class="share" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 15V3m0 0L8 7m4-4 4 4M6 11H5a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1h-1"/></svg> <?php $e( $t( 'in Safari (at the bottom or top of the screen).', 'dans Safari (en bas ou en haut de l’écran).' ) ); ?></li>
				<li><?php $e( $t( 'Choose “Add to Home Screen”. You may need to scroll down.', 'Choisissez « Sur l’écran d’accueil ». Il faudra peut-être faire défiler.' ) ); ?></li>
				<li><?php $e( $t( 'Tap “Add”.', 'Touchez « Ajouter ».' ) ); ?></li>
			</ol>
		</section>
		<p id="i-desktop" class="muted" hidden><?php $e( $t( 'On a computer? Open this link on your phone, then follow the steps for your phone.', 'Sur un ordinateur? Ouvrez ce lien sur votre téléphone, puis suivez les étapes pour votre téléphone.' ) ); ?></p>
	</div>
	<div class="box"><?php $e( $t( 'This link is your own card: keep it to yourself. If your phone is lost, sign in to the portal and replace your card under My card; this link then stops working.', 'Ce lien est votre propre carte : gardez-le pour vous. Si vous perdez votre téléphone, connectez-vous au portail et remplacez votre carte sous Ma carte; ce lien cessera alors de fonctionner.' ) ); ?></div>
<?php elseif ( 'replaced' === $state ) : ?>
	<div class="status bad" role="status"><div class="i" aria-hidden="true">✕</div><div><div class="l"><?php $e( $t( 'This card was replaced', 'Cette carte a été remplacée' ) ); ?></div><div class="s"><?php $e( $t( 'Sign in to the portal and open My card to put your new card on this phone.', 'Connectez-vous au portail et ouvrez Ma carte pour mettre votre nouvelle carte sur ce téléphone.' ) ); ?></div></div></div>
<?php else : ?>
	<div class="status bad" role="status"><div class="i" aria-hidden="true">✕</div><div><div class="l"><?php $e( $t( 'This card link isn’t valid', 'Ce lien de carte n’est pas valide' ) ); ?></div><div class="s"><?php $e( $t( 'Sign in to the portal and open My card to get the link to your card.', 'Connectez-vous au portail et ouvrez Ma carte pour obtenir le lien de votre carte.' ) ); ?></div></div></div>
<?php endif; ?>
	<div class="foot"><a href="<?php echo esc_url( $other ); ?>" lang="<?php echo $fr ? 'en' : 'fr'; ?>"><?php echo $fr ? 'English' : 'Français'; ?></a><a href="<?php echo esc_url( BCP_REST::portal_url() ); ?>"><?php $e( $t( 'Portal', 'Portail' ) ); ?></a></div>
</div>
<?php if ( 'ok' === $state ) : ?>
<script><?php echo $qr_js; // phpcs:ignore WordPress.Security.EscapeOutput ?></script>
<script>
(function () {
	var FR = <?php echo $fr ? 'true' : 'false'; ?>;
	var el = document.getElementById('qr');
	try {
		var q = qrcode(0, 'M'); q.addData(el.getAttribute('data-text')); q.make();
		var n = q.getModuleCount(), d = '';
		for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) if (q.isDark(r, c)) d += 'M' + (c + 2) + ' ' + (r + 2) + 'h1v1h-1z';
		el.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + (n + 4) + ' ' + (n + 4) + '" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path d="' + d + '" fill="#000"/></svg>';
	} catch (e) {}
	// When this copy was made, and a note when it is the saved copy (no connection).
	var up = document.getElementById('updated'), at = new Date(up.getAttribute('data-at'));
	var when = at.toLocaleString(FR ? 'fr-CA' : 'en-CA', { dateStyle: 'medium', timeStyle: 'short' });
	var stale = !navigator.onLine || (Date.now() - at.getTime() > 5 * 60 * 1000);
	up.innerHTML = '';
	up.appendChild(document.createTextNode((FR ? 'Mise à jour : ' : 'Updated ') + when));
	if (stale) { var b = document.createElement('b'); b.textContent = FR ? ' · copie enregistrée sur ce téléphone' : ' · saved copy on this phone'; up.appendChild(b); }
	// A saved copy can outlive the membership: say so once the expiry date has passed.
	var st = document.getElementById('status'), exp = st.getAttribute('data-expires');
	if (exp && st.getAttribute('data-current') === '1' && new Date().toISOString().slice(0, 10) > exp) {
		st.className = 'status warn';
		st.querySelector('.i').textContent = '!';
		st.querySelector('.l').textContent = FR ? 'Adhésion expirée' : 'Membership expired';
		var v = document.getElementById('validity'); if (v) v.textContent = (FR ? 'Expirée le ' : 'Expired ') + new Date(exp + 'T12:00').toLocaleDateString(FR ? 'fr-CA' : 'en-CA', { dateStyle: 'long' });
	}
	// Save the card for offline use.
	if ('serviceWorker' in navigator) navigator.serviceWorker.register(<?php echo wp_json_encode( add_query_arg( 'bcpcard_sw', '1', $home ) ); ?>, { scope: <?php echo wp_json_encode( $home . '?bcpcard' ); ?> }).catch(function () {});
	// How to add it to the home screen, unless it already opened from there.
	var standalone = (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;
	if (standalone) return;
	var ua = navigator.userAgent, ios = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1), android = /Android/.test(ua);
	var box = document.getElementById('install'); box.hidden = false;
	// the steps for this phone first; the other phone's steps folded underneath
	var mine = document.getElementById(ios ? 'i-ios' : 'i-android'), other = document.getElementById(ios ? 'i-android' : 'i-ios');
	if (!ios && !android) document.getElementById('i-desktop').hidden = false;
	if (ios || android) {
		box.insertBefore(mine, other);
		var d = document.createElement('details'), sm = document.createElement('summary');
		sm.textContent = (FR ? 'Instructions pour ' : 'Instructions for ') + other.querySelector('h3').textContent;
		other.querySelector('h3').hidden = true;
		d.appendChild(sm); box.insertBefore(d, other); d.appendChild(other);
	}
	var prompt = null, btn = document.getElementById('i-btn');
	window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); prompt = e; document.getElementById('i-android-btn').hidden = false; });
	btn.addEventListener('click', function () { if (prompt) { prompt.prompt(); prompt = null; document.getElementById('i-android-btn').hidden = true; } });
	window.addEventListener('appinstalled', function () { document.getElementById('install').hidden = true; });
})();
</script>
<?php endif; ?>
<?php do_action( 'bcu_recorder', 'portal', 'card-phone' ); // Usage & replay (Boxing Canada Tournaments plugin); only ever records signed-in people ?>
</body>
</html>
