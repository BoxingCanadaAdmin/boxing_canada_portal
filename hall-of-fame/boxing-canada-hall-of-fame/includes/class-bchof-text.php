<?php
/** The language of the page, and the words on the public pages in French. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_Text {

	private static $lang = '';

	const CATS = array(
		'athlete'       => array( 'Athlete', 'Athlète' ),
		'coach'         => array( 'Coach', 'Entraîneur' ),
		'official'      => array( 'Official', 'Officiel' ),
		'builder'       => array( 'Builder', 'Bâtisseur' ),
		'administrator' => array( 'Administrator', 'Administrateur' ),
	);

	const FR = array(
		'Awards' => 'Prix',
		'Award' => 'Prix',
		'All awards' => 'Tous les prix',
		'Manage the awards' => 'Gérer les prix',
		'No winners yet.' => 'Aucun lauréat pour le moment.',
		'Not awarded' => 'Non décerné',
		'Show all {n} years' => 'Afficher les {n} années',
		'No winner matches.' => 'Aucun lauréat ne correspond.',
		'No awards yet.' => 'Aucun prix pour le moment.',
		'Show all awards' => 'Afficher tous les prix',
		'Hidden: only the people who manage the Hall of Fame see this award.' => 'Masqué : seules les personnes qui gèrent le Panthéon voient ce prix.',
		'The annual awards of Boxing Canada and everyone who won them.' => 'Les prix annuels de Boxe Canada et toutes les personnes qui les ont reçus.',
		'Hall of Fame'                 => 'Panthéon',
		'Boxing Canada Hall of Fame'   => 'Panthéon de Boxe Canada',
		'Search by name'               => 'Rechercher un nom',
		'Category'                     => 'Catégorie',
		'All categories'               => 'Toutes les catégories',
		'Inducted'                     => 'Intronisation',
		'Any year'                     => 'Toutes les années',
		'Order'                        => 'Ordre',
		'By year'                      => 'Par année',
		'By name'                      => 'Par nom',
		'{n} members'                  => '{n} membres',
		'1 member'                     => '1 membre',
		'No member matches.'           => 'Aucun membre ne correspond.',
		'Show everyone'                => 'Afficher tout le monde',
		'All members'                  => 'Tous les membres',
		'Inducted in {y}'              => 'Intronisation en {y}',
		'Class of {y}'                 => 'Promotion {y}',
		'Born'                         => 'Naissance',
		'Died'                         => 'Décès',
		'Boxing clubs'                 => 'Clubs de boxe',
		'Boxing club'                  => 'Club de boxe',
		'Biography'                    => 'Biographie',
		'Boxing record'                => 'Palmarès',
		'Links'                        => 'Liens',
		'More photos'                  => 'Autres photos',
		'Photo: {c}'                   => 'Photo : {c}',
		'We don’t have a biography yet. Can you help?' => 'Nous n’avons pas encore de biographie. Pouvez-vous nous aider?',
		'Do you have a photo, a link or a memory to add, or see something to correct?' => 'Vous avez une photo, un lien ou un souvenir à ajouter, ou une erreur à signaler?',
		'Suggest a change or addition' => 'Proposer un changement ou un ajout',
		'This text is not available in English yet.' => 'Ce texte n’est offert qu’en français pour le moment.',
		'Previous'                     => 'Précédent',
		'Next'                         => 'Suivant',
		'opens in a new tab'           => 'ouvre un nouvel onglet',
		'This page doesn’t exist.'     => 'Cette page n’existe pas.',
		'Hidden: only the people who manage the Hall of Fame see this page.' => 'Masqué : seules les personnes qui gèrent le Panthéon voient cette page.',
		'This profile doesn’t exist.'  => 'Ce profil n’existe pas.',
		'From Boxing Canada'           => 'Une présentation de Boxe Canada',
		'Manage the Hall of Fame'      => 'Gérer le Panthéon',
		'Edit this profile'            => 'Modifier ce profil',
		'Boxing photo of {n}'          => 'Photo de boxe de {n}',
		'Close'                        => 'Fermer',
		// the national champions
		'Members'                      => 'Membres',
		'National champions'           => 'Champions nationaux',
		'Elite'                        => 'Élite',
		'Men'                          => 'Hommes',
		'Women'                        => 'Femmes',
		'Year'                         => 'Année',
		'Weight class'                 => 'Catégorie de poids',
		'All weight classes'           => 'Tous les poids',
		'Uncontested'                  => 'Non disputé',
		'Published results'            => 'Résultats publiés',
		'Opens in a new tab'           => 'S’ouvre dans un nouvel onglet',
		'1 title'                      => '1 titre',
		'{n} titles'                   => '{n} titres',
		'No champion matches.'         => 'Aucun champion ne correspond.',
		'Show the latest champions'    => 'Afficher les champions les plus récents',
		'In the Hall of Fame'          => 'Au Panthéon',
		'U19 was called Youth before.' => 'La catégorie U19 s’appelait auparavant « Youth ».',
		'U17 was called Junior before.' => 'La catégorie U17 s’appelait auparavant « Junior ».',
		'The Canadian boxing champions of every year, by weight class.' => 'Les champions canadiens de boxe de chaque année, par catégorie de poids.',
		'Manage the champions'         => 'Gérer les champions',
		'Manage'                       => 'Gérer',
		'View'                         => 'Affichage',
		'List'                         => 'Liste',
		'Timeline'                     => 'Chronologie',
		'Most decorated'               => 'Plus titrés',
		'Overall'                      => 'Au total',
		'Show all {n}'                 => 'Afficher les {n}',
		'Show fewer'                   => 'En afficher moins',
		'Classes that replaced one another over the years share one list. Overall counts every title in every class.' => 'Les catégories qui se sont remplacées au fil des ans partagent une liste. « Au total » compte tous les titres, dans toutes les catégories.',
		'All'                          => 'Tous',
		'Choose one or more weight classes.' => 'Choisissez une ou plusieurs catégories de poids.',
		'This weight class'            => 'Cette catégorie de poids',
		'Years when this class didn’t exist: the closest class, lighter where possible' => 'Années où cette catégorie n’existait pas : la catégorie la plus proche, plus légère si possible',
		// the form
		'Your suggestion is read by Boxing Canada before anything changes on the profile.' => 'Boxe Canada lit votre proposition avant tout changement au profil.',
		'Text'                         => 'Texte',
		'What is it about?'            => 'De quoi s’agit-il?',
		'Birth or death'               => 'Naissance ou décès',
		'Something else'               => 'Autre chose',
		'Your text'                    => 'Votre texte',
		'Write what should be added or corrected.' => 'Écrivez ce qu’il faut ajouter ou corriger.',
		'Start from the current text'  => 'Partir du texte actuel',
		'Change the text below. What you send would replace the current text.' => 'Modifiez le texte ci-dessous. Votre version remplacerait le texte actuel.',
		'Web address'                  => 'Adresse Web',
		'What is it?'                  => 'De quoi s’agit-il?',
		'Another link'                 => 'Un autre lien',
		'Photos'                       => 'Photos',
		'Choose photos'                => 'Choisir des photos',
		'Up to 5 photos, JPG, PNG or WebP, 10 MB each.' => 'Jusqu’à 5 photos, en JPG, PNG ou WebP, 10 Mo chacune.',
		'Headshot'                     => 'Portrait',
		'Boxing photo'                 => 'Photo de boxe',
		'Another photo'                => 'Autre photo',
		'Who is in it, where and when' => 'Qui, où et quand',
		'Who took it'                  => 'Auteur de la photo',
		'I took these photos, or I have permission to let Boxing Canada publish them.' => 'J’ai pris ces photos, ou j’ai la permission d’autoriser Boxe Canada à les publier.',
		'About you'                    => 'À propos de vous',
		'Your name'                    => 'Votre nom',
		'Your email'                   => 'Votre courriel',
		'How do you know this? (optional)' => 'Comment le savez-vous? (facultatif)',
		'For example: I am his daughter; I coached with her; it was in the newspaper.' => 'Par exemple : je suis sa fille; j’ai entraîné avec elle; c’était dans le journal.',
		'Your name and email are only seen by the people who review suggestions, in case they have a question.' => 'Seules les personnes qui examinent les propositions voient votre nom et votre courriel, au cas où elles auraient une question.',
		'Send the suggestion'          => 'Envoyer la proposition',
		'Sending…'                     => 'Envoi…',
		'Thank you! Boxing Canada will read your suggestion.' => 'Merci! Boxe Canada lira votre proposition.',
		'Back to the profile'          => 'Retour au profil',
		'Remove'                       => 'Retirer',
		'Add a text, a link or a photo first.' => 'Ajoutez d’abord un texte, un lien ou une photo.',
		'Write your name and your email address.' => 'Écrivez votre nom et votre adresse courriel.',
		'Confirm that these photos may be published.' => 'Confirmez que ces photos peuvent être publiées.',
		'Check the web address of the link.' => 'Vérifiez l’adresse Web du lien.',
		'This page was open for a long time. Reload it and try again.' => 'Cette page est ouverte depuis longtemps. Rechargez-la et réessayez.',
		'Too many suggestions from here in a short time. Try again in an hour.' => 'Trop de propositions en peu de temps. Réessayez dans une heure.',
		'Use a JPG, PNG or WebP picture.' => 'Utilisez une image JPG, PNG ou WebP.',
		'This picture is too large.'   => 'Cette image est trop lourde.',
		'The website could not save the picture.' => 'Le site Web n’a pas pu enregistrer l’image.',
		'The picture did not arrive. It may be too large for this website.' => 'L’image n’est pas arrivée. Elle est peut-être trop lourde pour ce site Web.',
		'Something went wrong. Check your internet and try again.' => 'Une erreur s’est produite. Vérifiez votre connexion et réessayez.',
		'Turn on JavaScript to send a suggestion.' => 'Activez JavaScript pour envoyer une proposition.',
	);

	/** hof_lang in the address, then the shortcode's own choice, then the choice shared by all the Boxing Canada apps, then WordPress's. */
	public static function lang() {
		if ( self::$lang ) {
			return self::$lang;
		}
		$ok = array( 'en', 'fr' );
		foreach ( array( 'hof_lang', 'lang' ) as $k ) {
			$l = isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ? sanitize_key( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $l, $ok, true ) ) {
				return $l;
			}
		}
		if ( function_exists( 'btm_request_lang' ) ) {
			return 'fr' === btm_request_lang() ? 'fr' : 'en';
		}
		$l = isset( $_COOKIE['btm_lang'] ) ? sanitize_key( wp_unslash( $_COOKIE['btm_lang'] ) ) : '';
		return in_array( $l, $ok, true ) ? $l : ( 0 === strpos( determine_locale(), 'fr' ) ? 'fr' : 'en' );
	}

	/** Fixes the language for what is drawn next ('' to go back to the page's own). */
	public static function force( $lang ) {
		self::$lang = in_array( $lang, array( 'en', 'fr' ), true ) ? $lang : '';
	}

	public static function t( $s, $vars = array() ) {
		$out = 'fr' === self::lang() && isset( self::FR[ $s ] ) ? self::FR[ $s ] : $s;
		foreach ( $vars as $k => $v ) {
			$out = str_replace( '{' . $k . '}', $v, $out );
		}
		return $out;
	}

	public static function cat( $key ) {
		return isset( self::CATS[ $key ] ) ? self::CATS[ $key ][ 'fr' === self::lang() ? 1 : 0 ] : '';
	}
}
