<?php
/** Rules of the Feedback forms and the numbers in their graphs, without WordPress: php tests/feedback_logic_test.php */
define( 'ABSPATH', __DIR__ );
function sanitize_text_field( $s ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( $s ) ); }
$dir = dirname( __DIR__ ) . '/feedback/boxing-canada-feedback/';
require $dir . 'includes/class-bcfb-form.php';
require $dir . 'includes/class-bcfb-stats.php';
$fails = 0;
$n     = 0;
function ok( $name, $got, $want = true ) {
	global $fails, $n;
	++$n;
	if ( $got !== $want ) {
		++$fails;
		echo "FAIL $name\n  got  " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n  want " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n";
	}
}
$q = function ( $id, $kind, $more = array() ) { return $more + array( 'id' => $id, 'kind' => $kind, 'text' => "Q $id", 'text_fr' => "Q $id fr" ); };
$o = function ( ...$ids ) { return array_map( function ( $x ) { $p = explode( '>', $x ); return array( 'id' => $p[0], 'text' => "T $p[0]", 'text_fr' => "F $p[0]", 'to' => $p[1] ?? '' ); }, $ids ); };

/* ---- the starter forms can be published as they are ---- */
$tpl = json_decode( file_get_contents( $dir . 'data/templates.json' ), true );
ok( 'ten starter forms', count( $tpl ), 10 );
foreach ( $tpl as $x ) {
	$m = BCFB_Form::clean( $x['map'] );
	$s = $x['settings'] + array( 'who' => 'anyone' );
	ok( $x['key'] . ': problems', BCFB_Form::problems( $m, $s ), array() );
	ok( $x['key'] . ': French', BCFB_Form::french( $m, $s ), array() );
	ok( $x['key'] . ': nothing lost', count( BCFB_Form::items( $m ) ), array_sum( array_map( function ( $s ) { return count( $s['items'] ); }, $x['map']['sections'] ) ) );
}

/* ---- paths ---- */
$map = BCFB_Form::clean( array( 'sections' => array(
	array( 'id' => 's1', 'items' => array( $q( 'a', 'one', array( 'required' => true, 'options' => $o( 'yes', 'no>s3', 'end>submit' ) ) ) ) ),
	array( 'id' => 's2', 'next' => 'submit', 'items' => array( $q( 'b', 'short', array( 'required' => true ) ) ) ),
	array( 'id' => 's3', 'next' => 's1', 'items' => array( $q( 'c', 'para' ) ) ),
) ) );
ok( 'no way back', $map['sections'][2]['next'], '' );
ok( 'path yes', BCFB_Form::path( $map, array( 'a' => 'yes' ) ), array( 0, 1 ) );
ok( 'path no', BCFB_Form::path( $map, array( 'a' => 'no' ) ), array( 0, 2 ) );
ok( 'path end', BCFB_Form::path( $map, array( 'a' => 'end' ) ), array( 0 ) );
ok( 'required off the path is not asked', BCFB_Form::answers( $map, array( 'a' => 'no', 'b' => 'x' ) ), array( array( 'a' => 'no' ), array() ) );
ok( 'required on the path', array_keys( BCFB_Form::answers( $map, array( 'a' => 'yes' ) )[1] ), array( 'b' ) );

/* ---- each kind of answer ---- */
$try = function ( $item, $v, $other = null ) {
	$m = BCFB_Form::clean( array( 'sections' => array( array( 'id' => 's', 'items' => array( $item ) ) ) ) );
	list( $keep, $bad ) = BCFB_Form::answers( $m, array( 'x' => $v, 'x~other' => $other ) );
	return $bad ? 'bad' : ( $keep ? $keep['x'] : null );
};
$cases = array(
	array( $q( 'x', 'short', array( 'check' => array( 'type' => 'email' ) ) ), array( array( 'a@b.ca', 'a@b.ca' ), array( 'a@b', 'bad' ), array( '', null ) ) ),
	array( $q( 'x', 'short', array( 'check' => array( 'type' => 'number', 'a' => '1', 'b' => '10' ) ) ), array( array( '2,5', '2,5' ), array( '11', 'bad' ), array( 'two', 'bad' ) ) ),
	array( $q( 'x', 'short', array( 'check' => array( 'type' => 'pattern', 'a' => '^[A-Z]{2}\d+$' ) ) ), array( array( 'ON12', 'ON12' ), array( 'on12', 'bad' ) ) ),
	array( $q( 'x', 'para', array( 'check' => array( 'type' => 'length', 'a' => '3', 'b' => '5' ) ) ), array( array( 'été', 'été' ), array( 'ab', 'bad' ), array( 'abcdef', 'bad' ) ) ),
	array( $q( 'x', 'many', array( 'options' => $o( 'p', 'q', 'r' ), 'pick_min' => 2, 'pick_max' => 2 ) ), array( array( array( 'p', 'q' ), array( 'p', 'q' ) ), array( array( 'p' ), 'bad' ), array( array( 'p', 'q', 'r' ), 'bad' ), array( array( 'zz', 'p' ), 'bad' ), array( array(), null ) ) ),
	array( $q( 'x', 'drop', array( 'options' => $o( 'p' ) ) ), array( array( 'p', 'p' ), array( '_other', 'bad' ) ) ),
	array( $q( 'x', 'scale', array( 'min' => 0, 'max' => 5 ) ), array( array( 0, 0 ), array( '5', 5 ), array( 6, 'bad' ) ) ),
	array( $q( 'x', 'rating', array( 'max' => 5 ) ), array( array( 1, 1 ), array( 0, 'bad' ) ) ),
	array( $q( 'x', 'grid', array( 'rows' => $o( 'r1', 'r2' ), 'options' => $o( 'p', 'q' ), 'one_each' => true ) ), array( array( array( 'r1' => 'p', 'r2' => 'q' ), array( 'r1' => 'p', 'r2' => 'q' ) ), array( array( 'r1' => 'p', 'r2' => 'p' ), 'bad' ), array( array( 'r1' => 'p' ), array( 'r1' => 'p' ) ) ) ),
	array( $q( 'x', 'grid', array( 'required' => true, 'rows' => $o( 'r1', 'r2' ), 'options' => $o( 'p', 'q' ) ) ), array( array( array( 'r1' => 'p' ), 'bad' ) ) ),
	array( $q( 'x', 'gridmany', array( 'rows' => $o( 'r1' ), 'options' => $o( 'p', 'q' ) ) ), array( array( array( 'r1' => array( 'p', 'q' ) ), array( 'r1' => array( 'p', 'q' ) ) ) ) ),
	array( $q( 'x', 'date' ), array( array( '2026-02-28', '2026-02-28' ), array( '2026-02-30', 'bad' ), array( '02-28', 'bad' ) ) ),
	array( $q( 'x', 'date', array( 'with_year' => false, 'with_time' => true ) ), array( array( '02-29T10:30', '02-29T10:30' ), array( '02-29', 'bad' ) ) ),
	array( $q( 'x', 'time' ), array( array( '23:59', '23:59' ), array( '24:00', 'bad' ) ) ),
	array( $q( 'x', 'time', array( 'duration' => true ) ), array( array( '1:05:09', '1:05:09' ), array( '1:75:00', 'bad' ) ) ),
	array( $q( 'x', 'file', array( 'max_files' => 1 ) ), array( array( array( array( 'file' => str_repeat( 'a', 32 ) . '.pdf', 'name' => 'a.pdf' ) ), array( array( 'file' => str_repeat( 'a', 32 ) . '.pdf', 'name' => 'a.pdf' ) ) ), array( array( array( 'file' => '../x', 'name' => 'x' ) ), null ) ) ),
);
foreach ( $cases as $c ) {
	foreach ( $c[1] as $t ) {
		ok( $c[0]['kind'] . ' ' . json_encode( $t[0] ), $try( $c[0], $t[0] ), $t[1] );
	}
}
$own = $q( 'x', 'one', array( 'options' => $o( 'p' ), 'other' => true ) );
ok( 'own answer', $try( $own, '_other', 'mine' ), '_other' );
ok( 'own answer without words', $try( $own, '_other', ' ' ), 'bad' );

/* ---- French ---- */
$m           = $map;
$m['sections'][0]['items'][0]['text_fr'] = '';
$m['copied'] = array( 'b|text' => 'Q b fr' );
ok( 'missing and copied French', BCFB_Form::french( $m, array( 'title' => 'T', 'title_fr' => 'T' ) ), array( 'a|text', 'b|text' ) );

/* ---- a changed question is a new one ---- */
$old = BCFB_Form::clean( array( 'sections' => array( array( 'id' => 's', 'items' => array( $q( 'k', 'scale', array( 'max' => 5 ) ), $q( 'l', 'one', array( 'options' => $o( 'p' ) ) ) ) ) ) ) );
$new = $old;
$new['sections'][0]['items'][0]['max']  = 10;
$new['sections'][0]['items'][1]['kind'] = 'drop';
$ids = array_keys( BCFB_Form::items( BCFB_Form::renew( $new, $old, function () { return 'new'; } ) ) );
ok( 'renewed', $ids, array( 'new', 'l' ) );
ok( 'both in the results', array_map( function ( $i ) { return $i['gone']; }, BCFB_Form::merged( array( BCFB_Form::renew( $new, $old, function () { return 'new'; } ), $old ) ) ), array( 'new' => false, 'l' => false, 'k' => true ) );

/* ---- answers from before ---- */
$sc = function ( $min, $max ) use ( $q ) { return array_values( BCFB_Form::items( BCFB_Form::clean( array( 'sections' => array( array( 'id' => 's', 'items' => array( $q( 'a', 'scale', array( 'min' => $min, 'max' => $max ) ) ) ) ) ) ) ) )[0]; };
ok( 'the same scale adds up', BCFB_Form::adds_up( $sc( 1, 5 ), $sc( 1, 5 ) ) );
ok( 'another scale does not', array( BCFB_Form::adds_up( $sc( 1, 5 ), $sc( 0, 5 ) ), BCFB_Form::adds_up( $sc( 1, 5 ), $sc( 1, 10 ) ) ), array( false, false ) );
ok( 'one answer and a drop-down add up', BCFB_Form::adds_up( array( 'kind' => 'one' ), array( 'kind' => 'drop' ) ) );

/* ---- numbers in graphs ---- */
$items = BCFB_Form::items( BCFB_Form::clean( array( 'sections' => array( array( 'id' => 's', 'items' => array(
	$q( 'sc', 'scale', array( 'max' => 5, 'measure' => 'overall' ) ), $q( 'ro', 'one', array( 'options' => $o( 'co', 'at' ), 'other' => true ) ), $q( 'mu', 'many', array( 'options' => $o( 'p', 'q' ) ) ), $q( 'gr', 'grid', array( 'rows' => $o( 'r1' ), 'options' => $o( 'p', 'q' ) ) ),
) ) ) ) ) );
$res = array();
foreach ( array( array( 5, 'co' ), array( 4, 'co' ), array( 3, 'co' ), array( 1, 'at' ), array( 2, '_other' ) ) as $k => $a ) {
	$res[] = array( 'id' => $k, 'about' => $k < 3 ? 'e1' : '', 'at' => $k < 4 ? '2026-11-02 00:00:00' : '2026-12-02 00:00:00', 'answers' => array( 'sc' => $a[0], 'ro' => $a[1], 'mu' => array( 'p', 'q' ), 'gr' => array( 'r1' => 'p' ) ) );
}
$g = function ( $type, $item, $by, $min = 1 ) use ( $items, $res ) { return BCFB_Stats::graph( $type, $item ? $items[ $item ] : null, $res, $by, $items, array( 'e1' => array( 'en' => 'E', 'fr' => 'E' ) ), $min ); };
ok( 'average', array_column( $g( 'score', 'sc', '' )['rows'], 'value' ), array( 3.0 ) );
ok( 'average by role', array_column( $g( 'score', 'sc', 'ro' )['rows'], 'value' ), array( 4.0, 1.0, 2.0 ) );
ok( 'small groups stay out', array( count( $g( 'score', 'sc', 'ro', 3 )['rows'] ), $g( 'score', 'sc', 'ro', 3 )['left_out'], $g( 'score', 'sc', 'ro', 3 )['n'] ), array( 1, 2, 3 ) );
ok( 'too few', array( $g( 'score', 'sc', '', 6 )['few'], $g( 'score', 'sc', '', 6 )['n'], $g( 'score', 'sc', '', 6 )['rows'] ), array( true, 0, array() ) );
ok( 'shares', array_column( $g( 'bars', 'ro', '' )['rows'], 'value' ), array( 60.0, 20.0, 20.0 ) );
ok( 'several answers', array_column( $g( 'bars', 'mu', '' )['rows'], 'value' ), array( 100.0, 100.0 ) );
ok( 'by month', array_column( $g( 'count', '', 'month' )['rows'], 'value' ), array( 4, 1 ) );
ok( 'by subject', array_column( $g( 'count', '', 'about' )['rows'], 'n' ), array( 3, 2 ) );
ok( 'grid', $g( 'stack', 'gr', '' )['rows'][0]['parts'], array( 5, 0 ) );
ok( 'a graph that does not fit', $g( 'score', 'ro', '' )['type'], 'bars' );
ok( 'compare', array_column( BCFB_Stats::compare( 'overall', array( array( array( 'en' => 'A', 'fr' => 'A' ), $items, $res ) ), 5 )['rows'], 'value' ), array( 50.0 ) );

/* ---- several questions, and year over year ---- */
$it = BCFB_Form::items( BCFB_Form::clean( array( 'sections' => array( array( 'id' => 's', 'items' => array(
	$q( 'a', 'scale', array( 'min' => 1, 'max' => 5 ) ), $q( 'b', 'scale', array( 'min' => 1, 'max' => 5 ) ), $q( 'z', 'scale', array( 'min' => 0, 'max' => 5 ) ), $q( 'y1', 'one', array( 'options' => $o( 'p', 'q' ) ) ), $q( 'y2', 'one', array( 'options' => $o( 'p', 'q' ) ) ), $q( 'y3', 'one', array( 'options' => $o( 'p', 'r' ) ) ),
) ) ) ) ) );
$rs = array();
foreach ( array( array( '2024', 2, 4, 'p' ), array( '2024', 4, 4, 'q' ), array( '2025', 5, 3, 'p' ), array( '2025', 5, 3, 'p' ), array( '2026', 1, null, 'q' ) ) as $k => $x ) {
	$rs[] = array( 'id' => $k, 'about' => '', 'at' => $x[0] . '-05-01 00:00:00', 'answers' => array_filter( array( 'a' => $x[1], 'b' => $x[2], 'z' => $x[1], 'y1' => $x[3], 'y2' => 'p' ), function ( $v ) { return null !== $v; } ) );
}
$mu = function ( $type, $ids, $by, $min = 1, $swap = false ) use ( $it, $rs ) { return BCFB_Stats::multi( $type, array_map( function ( $i ) use ( $it ) { return $it[ $i ]; }, $ids ), $rs, $by, $it, array(), $min, $swap ); };
$v  = function ( $d ) { return array_map( function ( $r ) { return array_map( function ( $c ) { return $c ? $c['value'] : null; }, $r['cells'] ); }, $d['rows'] ); };
ok( 'questions by year', array( array_column( $mu( 'score', array( 'a', 'b' ), 'year' )['series'], 'en' ), $v( $mu( 'score', array( 'a', 'b' ), 'year' ) ) ), array( array( '2024', '2025', '2026' ), array( array( 3.0, 5.0, 1.0 ), array( 4.0, 3.0, null ) ) ) );
ok( 'years by question', $v( $mu( 'score', array( 'a', 'b' ), 'year', 1, true ) ), array( array( 3.0, 4.0 ), array( 5.0, 3.0 ), array( 1.0, null ) ) );
ok( 'lines', array( $mu( 'line', array( 'a', 'b' ), '' )['view'], count( $mu( 'line', array( 'a', 'b' ), '' )['rows'] ) ), array( 'line', 3 ) );
ok( 'small years stay out, and so does the total', array( $v( $mu( 'score', array( 'a', 'b' ), 'year', 2 ) ), $mu( 'score', array( 'a', 'b' ), 'year', 2 )['n'], $mu( 'score', array( 'a', 'b' ), 'year', 2 )['left_out'] ), array( array( array( 3.0, 5.0 ), array( 4.0, 3.0 ) ), null, 1 ) );
ok( 'without groups', array_column( $mu( 'score', array( 'a', 'b' ), '' )['rows'], 'value' ), array( 3.4, 3.5 ) );
ok( 'different scales become percentages', array( $mu( 'score', array( 'a', 'z' ), '' )['unit'], array_column( $mu( 'score', array( 'a', 'z' ), '' )['rows'], 'value' ) ), array( 'percent', array( 60.0, 68.0 ) ) );
ok( 'choices by year', $v( $mu( 'bars', array( 'y1' ), 'year' ) ), array( array( 50.0, 100.0, 0.0 ), array( 50.0, 0.0, 100.0 ) ) );
ok( 'choices of two questions', $v( $mu( 'bars', array( 'y1', 'y2' ), '' ) ), array( array( 60.0, 100.0 ), array( 40.0, 0.0 ) ) );
ok( 'shares under each other', array_column( $mu( 'stack', array( 'y1', 'y2' ), 'year' )['rows'], 'parts' )[1], array( 2, 0 ) );
ok( 'what goes together', array( BCFB_Stats::together( $it['y1'], $it['y2'], 'bars' ), BCFB_Stats::together( $it['y1'], $it['y3'], 'bars' ), BCFB_Stats::together( $it['a'], $it['z'], 'score' ), BCFB_Stats::together( $it['a'], $it['z'], 'stack' ), BCFB_Stats::together( $it['a'], $it['y1'], 'score' ) ), array( true, false, true, false, false ) );
ok( 'one question by year', array_column( BCFB_Stats::graph( 'score', $it['a'], $rs, 'year', $it, array(), 1 )['rows'], 'value' ), array( 3.0, 5.0, 1.0 ) );

$sum = BCFB_Stats::summary( $items, $res );
ok( 'summary', array( $sum['sc']['avg'], $sum['ro']['n'] ), array( 3.0, 5 ) );

echo $fails ? "$fails of $n failed\n" : "All $n checks passed\n";
exit( $fails ? 1 : 0 );
