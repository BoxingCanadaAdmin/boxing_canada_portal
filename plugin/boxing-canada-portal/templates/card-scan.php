<?php
/**
 * The page a phone camera opens when it scans a membership card.
 *
 * Variables from BCP_Cards::scan_page(): $res (lookup result or WP_Error), $view (what this
 * person may see, or null), $scopes, $self, $fr, $limited.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$t = function ( $en, $fr_text ) use ( $fr ) {
	return $fr ? $fr_text : $en;
};
$e    = function ( $s ) { echo esc_html( $s ); };
$date = function ( $d ) use ( $fr ) {
	if ( ! $d ) {
		return '—';
	}
	$ts = strtotime( $d );
	return $ts ? wp_date( $fr ? 'j F Y' : 'F j, Y', $ts ) : $d;
};
$m      = $view ? $view['member'] : null;
$status = $m ? $m['status'] : ( is_wp_error( $res ) ? $res->get_error_code() : '' );
$tone   = array(
	'current'          => array( '#1C7548', '#E6F4EA', '✓', $t( 'Current registered participant', 'Participant inscrit en règle' ) ),
	'expired'          => array( '#9A5B00', '#FFF4E0', '!', $t( 'Membership expired', 'Adhésion expirée' ) ),
	'pending'          => array( '#9A5B00', '#FFF4E0', '…', $t( 'Membership pending approval', 'Adhésion en attente d’approbation' ) ),
	'inactive'         => array( '#8A1020', '#FDECEE', '✕', $t( 'Not an active registered participant', 'Participant inscrit inactif' ) ),
	'sign_in_required' => array( '#1D4E89', '#E8F0FA', '?', $t( 'Valid card: sign in to see the membership', 'Carte valide : connectez-vous pour voir l’adhésion' ) ),
	'bcp_card_revoked' => array( '#8A1020', '#FDECEE', '✕', $t( 'This card has been cancelled', 'Cette carte a été annulée' ) ),
	'bcp_card_unknown' => array( '#8A1020', '#FDECEE', '✕', $t( 'Not a valid Boxing Canada card', 'Carte de Boxe Canada non valide' ) ),
	'bcp_rate'         => array( '#5A5F6B', '#F1F2F4', '…', $t( 'Too many checks from this device. Try again in a few minutes.', 'Trop de vérifications depuis cet appareil. Réessayez dans quelques minutes.' ) ),
);
$tn         = isset( $tone[ $status ] ) ? $tone[ $status ] : $tone['bcp_card_unknown'];
$portal     = BCP_REST::portal_url();
$here       = add_query_arg( array( 'mc' => rawurlencode( isset( $_GET['mc'] ) ? sanitize_text_field( wp_unslash( $_GET['mc'] ) ) : '' ) ), home_url( '/' ) );
$other_lang = add_query_arg( 'lang', $fr ? 'en' : 'fr', $here );
$row        = function ( $label, $value ) use ( $e ) {
	if ( '' === (string) $value || null === $value ) {
		return;
	}
	echo '<div class="row"><dt>';
	$e( $label );
	echo '</dt><dd>';
	$e( $value );
	echo '</dd></div>';
};
$roles = array(
	'boxer'    => $t( 'Boxer', 'Boxeur' ),
	'coach'    => $t( 'Coach', 'Entraîneur' ),
	'official' => $t( 'Official', 'Officiel' ),
	'medical'  => $t( 'Medical Official', 'Officiel médical' ),
	'ptso'     => $t( 'PTSO Administrator', 'Administrateur OPTS' ),
	'nsoadmin' => $t( 'NSO Administrator', 'Administrateur ONS' ),
);
?><!DOCTYPE html>
<html lang="<?php echo $fr ? 'fr' : 'en'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php $e( $t( 'Participant card check', 'Vérification de la carte de participant' ) ); ?> · Boxing Canada</title>
<link rel="icon" href="<?php echo esc_url( BCP_URL . 'assets/img/icon.png' ); ?>">
<style>
:root { --ink:#1B1F27; --muted:#5A5F6B; --line:#E1E3E8; --maple:#C8102E; }
* { box-sizing: border-box; }
body { margin:0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink); background:#F5F6F8; }
.wrap { max-width: 520px; margin: 0 auto; padding: 16px; }
header { display:flex; align-items:center; gap:12px; margin-bottom:14px; }
header img { width:48px; height:48px; border-radius:8px; background:#fff; border:1px solid var(--line); object-fit:contain; }
header .t1 { font-weight:800; color:var(--maple); letter-spacing:.04em; font-size:13px; text-transform:uppercase; }
header .t2 { font-weight:700; font-size:18px; }
header a, .foot a { display:inline-flex; align-items:center; min-height:40px; padding:4px 14px; border:1px solid #AAB4C2; border-radius:6px; background:#fff; color:#172031; font-size:14px; font-weight:600; text-decoration:none; }
header a { margin-left:auto; }
.status { border-radius:14px; padding:22px 18px; text-align:center; border:2px solid; }
.status .icon { font-size:44px; line-height:1; font-weight:800; }
.status .label { font-size:22px; font-weight:800; margin-top:8px; }
.status .sub { margin-top:6px; font-size:15px; }
.card { background:#fff; border:1px solid var(--line); border-radius:14px; margin-top:14px; overflow:hidden; }
.card h2 { margin:0; padding:10px 14px; font-size:14px; text-transform:uppercase; letter-spacing:.04em; color:var(--muted); background:#FAFAFB; border-bottom:1px solid var(--line); }
dl { margin:0; }
.row { display:grid; grid-template-columns: 42% 58%; gap:8px; padding:9px 14px; border-bottom:1px solid var(--line); font-size:15px; }
.row:last-child { border-bottom:0; }
dt { color:var(--muted); }
dd { margin:0; font-weight:600; overflow-wrap:anywhere; }
.big { font-size:24px; font-weight:800; padding:14px 14px 4px; }
.pill { display:inline-block; border-radius:999px; padding:3px 10px; font-size:13px; font-weight:700; }
.foot { margin-top:16px; font-size:13px; color:var(--muted); text-align:center; line-height:1.5; }
.foot a { margin:6px 0; }
</style>
</head>
<body>
<?php
/** The website's own header (logo, menu, English / Français) when the site provides one. */
do_action( 'bcp_site_header' );
$bcp_site_head = (bool) has_action( 'bcp_site_header' );
?>
<div class="wrap">
	<header>
		<?php if ( ! $bcp_site_head ) : ?><img src="<?php echo esc_url( BCP_URL . 'assets/img/icon.png' ); ?>" alt="Boxing Canada"><?php endif; ?>
		<div><?php if ( ! $bcp_site_head ) : ?><div class="t1"><?php $e( $t( 'Boxing Canada', 'Boxe Canada' ) ); ?></div><?php endif; ?><div class="t2"><?php $e( $t( 'Membership card check', 'Vérification de la carte' ) ); ?></div></div>
		<?php if ( ! $bcp_site_head ) : ?><a href="<?php echo esc_url( $other_lang ); ?>"><?php echo $fr ? 'English' : 'Français'; ?></a><?php endif; ?>
	</header>

	<section class="status" style="border-color:<?php echo esc_attr( $tn[0] ); ?>;background:<?php echo esc_attr( $tn[1] ); ?>;color:<?php echo esc_attr( $tn[0] ); ?>" role="status">
		<div class="icon" aria-hidden="true"><?php $e( $tn[2] ); ?></div>
		<div class="label"><?php $e( $tn[3] ); ?></div>
		<?php if ( $m && isset( $m['membershipType'] ) ) : ?>
			<div class="sub"><?php $e( $m['membershipType'] ); ?><?php if ( ! empty( $m['expiresOn'] ) ) : ?> · <?php $e( ( $m['current'] ? $t( 'valid until ', 'valide jusqu’au ' ) : $t( 'expired ', 'expirée le ' ) ) . $date( $m['expiresOn'] ) ); ?><?php endif; ?></div>
		<?php endif; ?>
		<?php if ( 'bcp_card_revoked' === $status ) : ?>
			<div class="sub"><?php $e( $t( 'Ask the registered participant for their current card.', 'Demandez au participant inscrit sa carte actuelle.' ) ); ?></div>
		<?php endif; ?>
	</section>

	<?php if ( $m && ! empty( $view['public'] ) && ! empty( $m['displayName'] ) ) : ?>
		<div class="card"><div class="big"><?php $e( $m['displayName'] ); ?></div><p style="margin:0;padding:0 14px 14px;color:var(--muted);font-size:14px"><?php $e( $t( 'Check that this matches the name printed on the card.', 'Vérifiez que ce nom correspond à celui imprimé sur la carte.' ) ); ?></p></div>
	<?php endif; ?>

	<?php if ( $m && empty( $view['public'] ) ) : ?>
		<div class="card">
			<div class="big"><?php $e( ( isset( $m['firstName'] ) ? $m['firstName'] . ' ' . $m['lastName'] : '' ) ); ?></div>
			<dl>
				<?php
				$row( $t( 'Participant number', 'Numéro de participant' ), isset( $m['membershipId'] ) ? $m['membershipId'] : '' );
				$row( $t( 'Trackie number', 'Numéro Trackie' ), isset( $m['trackieNumber'] ) ? $m['trackieNumber'] : '' );
				$row( $t( 'Role', 'Rôle' ), isset( $roles[ $m['role'] ] ) ? $roles[ $m['role'] ] : $m['role'] );
				$row( $t( 'Membership type', 'Type d’adhésion' ), $m['membershipType'] . ( ! empty( $m['category'] ) && $m['category'] !== $m['membershipType'] ? ' (' . $m['category'] . ')' : '' ) );
				$row( $t( 'Province', 'Province' ), isset( $m['provinceName'] ) ? $m['provinceName'] : '' );
				$row( $t( 'Club', 'Club' ), isset( $m['club'] ) ? $m['club'] : '' );
				$row( $t( 'Email', 'Courriel' ), isset( $m['email'] ) ? $m['email'] : '' );
				$row( $t( 'Phone', 'Téléphone' ), isset( $m['phone'] ) ? $m['phone'] : '' );
				?>
			</dl>
		</div>
		<?php if ( array_key_exists( 'gender', $m ) ) : ?>
			<div class="card"><h2><?php $e( $t( 'Competition', 'Compétition' ) ); ?></h2><dl>
				<?php
				$row( $t( 'Gender', 'Genre' ), 'F' === $m['gender'] ? $t( 'Female', 'Femme' ) : ( 'M' === $m['gender'] ? $t( 'Male', 'Homme' ) : $m['gender'] ) );
				$row( $t( 'Date of birth', 'Date de naissance' ), $m['dob'] ? $date( $m['dob'] ) . ( null !== $m['age'] ? ' (' . $m['age'] . ')' : '' ) : '' );
				if ( isset( $m['classification'] ) ) {
					$row( $t( 'Classification', 'Classement' ), 'open' === $m['classification'] ? 'Open' : 'Novice' );
				}
				if ( ! empty( $m['nationalTeamLevel'] ) ) {
					$row( $t( 'National Team', 'Équipe nationale' ), ucwords( str_replace( '_', ' ', $m['nationalTeamLevel'] ) ) );
				}
				if ( ! empty( $m['eligibility'] ) ) {
					$el = $m['eligibility'];
					echo '<div class="row"><dt>' . esc_html( $t( 'Eligible to compete', 'Admissible à la compétition' ) ) . '</dt><dd><span class="pill" style="background:' . ( $el['eligible'] ? '#E6F4EA;color:#1C7548' : '#FDECEE;color:#8A1020' ) . '">' . esc_html( $el['label'] ) . '</span>' . ( $el['annualMedicalValidUntil'] ? '<div style="font-weight:400;color:var(--muted);font-size:13px;margin-top:4px">' . esc_html( $t( 'Annual Medical valid until ', 'Examen médical annuel valide jusqu’au ' ) . $date( $el['annualMedicalValidUntil'] ) ) . '</div>' : '' ) . '</dd></div>';
				}
				if ( ! empty( $m['scatFollowUpNeeded'] ) ) {
					echo '<div class="row"><dt>SCAT6</dt><dd><span class="pill" style="background:#FDECEE;color:#8A1020">' . esc_html( $t( 'Practitioner follow-up needed', 'Suivi par un praticien requis' ) ) . '</span></dd></div>';
				}
				if ( ! empty( $m['coaches'] ) ) {
					$row( $t( 'Coaches', 'Entraîneurs' ), implode( ', ', array_column( $m['coaches'], 'name' ) ) );
				}
				?>
			</dl></div>
		<?php endif; ?>
		<?php if ( ! empty( $m['certifications'] ) || ! empty( $m['nccp'] ) || ! empty( $m['clubManagerOf'] ) ) : ?>
			<div class="card"><h2><?php $e( $t( 'Credentials', 'Qualifications' ) ); ?></h2><dl>
				<?php
				$row( 'NCCP #', $m['nccp'] );
				foreach ( (array) $m['certifications'] as $cert ) {
					$row( 'prog-official' === $cert['program'] ? $t( 'Officiating level', 'Niveau d’officiel' ) : $t( 'Coaching level', 'Niveau d’entraîneur' ), $cert['level'] );
				}
				$row( $t( 'Club manager', 'Gestionnaire de club' ), $m['clubManagerOf'] );
				$row( $t( 'Evaluator', 'Évaluateur' ), $m['evaluator'] ? $t( 'Yes', 'Oui' ) : '' );
				?>
			</dl></div>
		<?php endif; ?>
	<?php endif; ?>

	<p class="foot">
		<?php $e( $t( 'Checked ', 'Vérifié le ' ) . wp_date( $fr ? 'j F Y, H \h i' : 'F j, Y, g:i a' ) ); ?>.
		<?php if ( $self ) : ?><br><?php $e( $t( 'This is your own card.', 'C’est votre propre carte.' ) ); ?><?php endif; ?>
		<?php if ( ! $self && ! is_user_logged_in() && ! is_wp_error( $res ) && $m ) : ?><br><?php $e( $t( 'Is this your card? ', 'C’est votre carte? ' ) ); ?><a href="<?php echo esc_url( add_query_arg( 'cardsignin', rawurlencode( isset( $_GET['mc'] ) ? sanitize_text_field( wp_unslash( $_GET['mc'] ) ) : '' ), $portal ) ); ?>"><?php $e( $t( 'Sign in to the portal with it', 'Connectez-vous au portail avec elle' ) ); ?></a>.<?php endif; ?>
		<?php if ( ! $scopes && ! $self && ! is_wp_error( $res ) ) : ?><br><?php $e( $t( 'Officials, medical staff and administrators: ', 'Officiels, personnel médical et administrateurs : ' ) ); ?><a href="<?php echo esc_url( $portal ); ?>"><?php $e( $t( 'sign in to the portal', 'connectez-vous au portail' ) ); ?></a><?php $e( $t( ', then scan again for the full details.', ', puis numérisez de nouveau pour voir tous les détails.' ) ); ?><?php endif; ?>
	</p>
</div>
<?php do_action( 'bcu_recorder', 'portal', 'card-scan' ); // Usage & replay (Boxing Canada Tournaments plugin); only ever records signed-in people ?>
</body>
</html>
