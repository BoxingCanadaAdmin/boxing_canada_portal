<?php
/** For other plugins on this website. Check with function_exists() first: this plugin may not be installed. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A graph as HTML, ready to print. $token is the graph's key (Feedback > Graphs > Share). '' when it isn't public. */
function bcfb_graph( $token, $lang = '' ) {
	return BCFB_Graphs::html( $token, $lang );
}

/** A graph's numbers: { title, type, unit, n, rows: [ { label: { en, fr }, n, value or parts } ], cols, … }. null when it isn't public. */
function bcfb_graph_data( $token ) {
	return BCFB_Graphs::open( $token );
}

/** The address of a form by its address name, or '' when it isn't open. $about: what it is about, { key, en, fr }. */
function bcfb_form_url( $slug, $about = array() ) {
	$f = BCFB_DB::by_slug( $slug );
	if ( ! $f || BCFB_DB::closed( $f ) ) {
		return '';
	}
	$key = ! empty( $about['key'] ) ? BCFB_DB::subject( $f->id, $about['key'], $about['en'] ?? $about['key'], $about['fr'] ?? '' ) : '';
	return BCFB_Page::form_url( $f, $key ? array( 'about' => $key ) : array() );
}

/**
 * Asks a person for feedback with the form that is set to be sent for $trigger (see the filter bcfb_triggers).
 * $person: { portal_id or user_id or email, name, lang }. $about: { key, en, fr, once }.
 * The same without a check whether this plugin is here: do_action( 'bcfb_ask', $trigger, $person, $about ).
 * Returns the person's own link, or ''.
 */
function bcfb_ask( $trigger, $person, $about = array() ) {
	$i = BCFB_People::ask( $trigger, $person, $about );
	$f = $i && ! $i->done ? BCFB_DB::form( (int) $i->form_id ) : null;
	return $f ? BCFB_Page::form_url( $f, array( 'i' => $i->token ) ) : '';
}
