<?php
/* Rules of Learning courses (paths, quizzes, scores), without a browser or database:  php tests/learning_logic_test.php */
define( 'ABSPATH', '/' );
function sanitize_text_field( $s ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( $s ) ); }
function wp_check_invalid_utf8( $s ) { return $s; }
function esc_url_raw( $s ) { return $s; }
function remove_accents( $s ) { return strtr( $s, array( 'é' => 'e', 'É' => 'E', 'ê' => 'e' ) ); }
require __DIR__ . '/../learning/boxing-canada-learning/includes/class-bcl-course.php';

$fails = 0;
function ok( $what, $got, $want = true ) {
	global $fails;
	if ( $got !== $want ) { $fails++; echo "FAIL $what: got ", json_encode( $got ), ', want ', json_encode( $want ), "\n"; } else { echo "ok   $what\n"; }
}
$slide = function ( $id ) { return array( 'id' => $id, 'type' => 'slide', 'file' => str_repeat( 'a', 32 ) . '.jpg' ); };
$quiz  = function ( $id, $o = array() ) {
	return array_merge( array( 'id' => $id, 'type' => 'quiz', 'pass' => 50, 'tries' => 2, 'must' => false, 'counts' => true, 'questions' => array(
		array( 'id' => 'one', 'kind' => 'one', 'text' => 'Q1', 'options' => array( array( 'id' => 'a', 'text' => 'A', 'ok' => true ), array( 'id' => 'b', 'text' => 'B' ) ) ),
		array( 'id' => 'many', 'kind' => 'many', 'text' => 'Q2', 'options' => array( array( 'id' => 'a', 'text' => 'A', 'ok' => true ), array( 'id' => 'b', 'text' => 'B', 'ok' => true ), array( 'id' => 'c', 'text' => 'C' ) ) ),
		array( 'id' => 'short', 'kind' => 'short', 'text' => 'Q3', 'points' => 2, 'answers' => array( 'Touché', "The referee's hand" ) ),
	) ), $o );
};
$all = array( 'one' => array( 'a' ), 'many' => array( 'b', 'a' ), 'short' => ' TOUCHE. ' );   // 4 of 4
$map = BCL_Course::clean( array( 'start' => 'A', 'sets' => array(
	array( 'id' => 'a', 'name' => 'Main', 'items' => array( $slide( 's1' ), $quiz( 'q1' ), $slide( 's2' ) ), 'next' => array( 'type' => 'score', 'min' => 70, 'pass' => 'b', 'fail' => 'r' ) ),
	array( 'id' => 'r', 'name' => 'Review', 'items' => array( $slide( 's3' ) ), 'next' => array( 'type' => 'set', 'to' => 'a' ) ),
	array( 'id' => 'b', 'name' => 'Pick', 'items' => array( $slide( 's4' ) ), 'next' => array( 'type' => 'choice', 'options' => array( array( 'id' => 'o1', 'label' => 'C', 'to' => 'c' ), array( 'id' => 'o2', 'label' => 'End', 'to' => 'finish' ) ) ) ),
	array( 'id' => 'c', 'name' => 'Last', 'items' => array( $quiz( 'q2', array( 'must' => true, 'pass' => 100, 'tries' => 2 ) ) ), 'next' => array( 'type' => 'finish' ) ),
) ) );
ok( 'a good course has no problems', BCL_Course::problems( $map ), array() );
ok( 'every set is reachable', count( BCL_Course::reachable( $map ) ), 4 );

$q = $map['sets'][0]['items'][1];
ok( 'full marks', BCL_Course::grade( $q, $all )['earned'], 4 );
ok( 'a part of several answers is wrong', BCL_Course::grade( $q, array( 'many' => array( 'a' ) ) )['earned'], 0 );
ok( 'one too many is wrong', BCL_Course::grade( $q, array( 'many' => array( 'a', 'b', 'c' ) ) )['earned'], 0 );
ok( 'curly apostrophe', BCL_Course::grade( $q, array( 'short' => 'the referee’s hand' ) )['earned'], 2 );
ok( 'rubbish answers don’t crash', BCL_Course::grade( $q, array( 'one' => array( array( 'x' ) ), 'many' => 'a', 'short' => array( 1 ) ) )['earned'], 0 );
$pub = json_encode( BCL_Course::public_quiz( $q, false ) );
ok( 'answers are not sent out', false === strpos( $pub, '"ok"' ) && false === strpos( $pub, 'Touch' ) );

$s = BCL_Course::begin( $map );
ok( 'no jumping ahead', BCL_Course::go( $map, $s, 2 ), 'Go through the slides in order.' );
ok( 'no quiz before its turn', BCL_Course::answer( $map, $s, 'q1', $all ), 'Go through the slides in order.' );
$s = BCL_Course::go( $map, $s, 1 );
ok( 'quiz holds the learner', BCL_Course::go( $map, $s, 2 ), 'Finish the quiz first.' );
$s = BCL_Course::answer( $map, $s, 'q1', array( 'one' => array( 'a' ) ) );   // 1 of 4
$v = json_encode( BCL_Course::view( $map, $s, false ) );
ok( 'answers stay hidden while tries are left', false === strpos( $v, '"ok"' ) );
$s = BCL_Course::answer( $map, $s, 'q1', array() );
ok( 'tries run out', BCL_Course::answer( $map, $s, 'q1', $all ), 'This quiz is already finished.' );
ok( 'then the answers show', false !== strpos( json_encode( BCL_Course::view( $map, $s, false ) ), '"ok"' ) );
$s = BCL_Course::go( $map, BCL_Course::go( $map, $s, 2 ), 3 );
ok( 'low score goes to the review', end( $s['path'] ), 'r' );
$s = BCL_Course::go( $map, $s, 1 );
ok( 'the review leads back', $s['path'], array( 'a', 'r', 'a' ) );
$s = BCL_Course::go( $map, $s, 1 );
ok( 'the quiz starts over on the second visit', BCL_Course::go( $map, $s, 2 ), 'Finish the quiz first.' );
$s = BCL_Course::answer( $map, $s, 'q1', $all );
$s = BCL_Course::go( $map, BCL_Course::go( $map, $s, 2 ), 3 );
ok( 'high score goes on', end( $s['path'] ), 'b' );
$c = BCL_Course::go( $map, $s, 1 );
ok( 'the choice waits', array( end( $c['path'] ), $c['at'] ), array( 'b', 1 ) );
ok( 'the choice doesn’t say where it leads', false === strpos( json_encode( BCL_Course::view( $map, $c, false )['choice'] ), '"to"' ) );
ok( 'a choice before the end is refused', is_string( BCL_Course::choose( $map, $s, 'o2' ) ) );
ok( 'an unknown path is refused', is_string( BCL_Course::choose( $map, $c, 'zz' ) ) );
$e = BCL_Course::choose( $map, $c, 'o2' );
ok( 'choosing the end finishes; the later visit counts', BCL_Course::result( $map, $e, 80 ), array( 'score' => 100.0, 'passed' => true ) );
$d = BCL_Course::choose( $map, $c, 'o1' );
$d = BCL_Course::answer( $map, $d, 'q2', array( 'one' => array( 'a' ) ) );
ok( 'a must-pass quiz holds', BCL_Course::go( $map, $d, 1 ), 'Finish the quiz first.' );
$d = BCL_Course::answer( $map, $d, 'q2', array() );
ok( 'out of tries on a must-pass quiz fails the course', array( $d['ended'], BCL_Course::result( $map, $d, 0 )['passed'] ), array( true, false ) );

$bad = $map;
$bad['sets'][1]['next']['to'] = 'r';
$t = array_column( BCL_Course::problems( $bad ), 'text' );
ok( 'a circle without a way out is found', in_array( 'This path never reaches the end of the course.', $t, true ) );
$bad = $map; $bad['sets'][0]['next']['fail'] = 'gone';
ok( 'a path to nowhere is found', array_column( BCL_Course::problems( $bad ), 'text' ), array( 'Choose where to go after this slide set.' ) );
ok( 'no script in the map', BCL_Course::clean( array( 'sets' => array( array( 'id' => 'a', 'name' => '<script>x</script>Hi', 'items' => array( array( 'id' => 'z', 'type' => 'slide', 'file' => '../../wp-config.php' ) ) ) ) ) )['sets'][0]['items'][0]['file'], '' );
ok( 'junk is not a course', BCL_Course::clean( 'x' ), array( 'start' => '', 'sets' => array(), 'mt' => array(), 'files' => array(), 'copied' => array() ) );
ok( '"less than" stays in a question', BCL_Course::clean( array( 'sets' => array( array( 'id' => 'a', 'items' => array( array( 'id' => 'z', 'type' => 'video', 'title' => 'Under <3 points' ) ) ) ) ) )['sets'][0]['items'][0]['title'], 'Under <3 points' );

/* answers in a random order */
$opts  = function ( $names ) { return array_map( function ( $n, $k ) { return array( 'id' => 'o' . $k, 'text' => $n ); }, $names, array_keys( $names ) ); };
$mixed = function ( $names, $seed, $on = true ) use ( $opts ) {
	$c = BCL_Course::clean( array( 'sets' => array( array( 'id' => 'a', 'items' => array( array( 'id' => 'q', 'type' => 'quiz', 'shuffle' => $on, 'questions' => array( array( 'id' => 'x', 'kind' => 'one', 'text' => 'Q', 'options' => $opts( $names ) ) ) ) ) ) ) ) );
	return implode( ',', array_column( BCL_Course::mix( $c['sets'][0]['items'][0], $seed )['questions'][0]['options'], 'text' ) );
};
$abcd = array( 'A', 'B', 'C', 'D' ); $seen = array(); $firsts = array_fill_keys( $abcd, 0 );
for ( $n = 0; $n < 400; $n++ ) { $m = $mixed( $abcd, "run$n" ); $seen[ $m ] = 1; $firsts[ $m[0] ]++; }
ok( 'every order comes up, each answer first about equally often', array( count( $seen ), min( $firsts ) > 60 ), array( 24, true ) );
ok( 'the same order when loaded again', $mixed( $abcd, 'run7' ), $mixed( $abcd, 'run7' ) );
ok( 'only when asked for', $mixed( $abcd, 'run7', false ), 'A,B,C,D' );
$last = array(); $tf = array();
for ( $n = 0; $n < 30; $n++ ) { $last[ substr( $mixed( array( 'A', 'B', 'All of the above' ), $n ), 4 ) ] = 1; $tf[ $mixed( array( 'True', 'False' ), $n ) ] = 1; }
ok( '"All of the above" stays last, True before False', array( array_keys( $last ), array_keys( $tf ) ), array( array( 'All of the above' ), array( 'True,False' ) ) );

/* attached files */
$att = function ( $f ) use ( $map ) { return BCL_Course::clean( array( 'files' => array( array( 'id' => 'f1' ) + $f ) ) + $map ); };
$pdf = 'f' . str_repeat( 'b', 32 ) . '.pdf';
$bad = $att( array( 'title' => 'T', 'file' => '../../wp-config.php', 'file_fr' => 'f' . str_repeat( 'b', 32 ) . '.php', 'link_fr' => '' ) );
ok( 'only known kinds of files', array( $bad['files'][0]['file'], $bad['files'][0]['file_fr'] ), array( '', '' ) );
ok( 'a file needs a title and a place', array( array_column( BCL_Course::problems( $bad ), 'text' ), BCL_Course::problems( $att( array( 'title' => 'T', 'link' => 'https://example.org' ) ) ) ), array( array( 'An attached file needs a title, and an upload or a link.' ), array() ) );
$lack = function ( $f ) use ( $att ) { return in_array( 'An attached file has no complete French version.', array_column( BCL_Course::french( $att( $f + array( 'title' => 'T', 'title_fr' => 'T' ) ), array( 'title' => 'T', 'title_fr' => 'T', 'about' => '', 'about_fr' => '' ) ), 'text' ), true ); };
ok( 'a file needs its French', array( $lack( array( 'file' => $pdf ) ), $lack( array( 'file' => $pdf, 'link_fr' => 'https://example.org' ) ), $lack( array( 'file' => $pdf, 'same' => true ) ), $lack( array( 'file' => $pdf, 'same' => true, 'about' => 'D' ) ) ), array( true, false, false, true ) );

/* the French version */
$names = array( 'title' => 'T', 'title_fr' => 'T', 'about' => '', 'about_fr' => '', 'show_notes' => false );
$texts = function ( $m, $s ) { return array_values( array_unique( array_column( BCL_Course::french( $m, $s ), 'text' ) ) ); };
$one   = function ( $item, $next = array( 'type' => 'finish' ) ) { return BCL_Course::clean( array( 'start' => 'a', 'sets' => array( array( 'id' => 'a', 'name' => 'Only for the author', 'items' => array( $item ), 'next' => $next ) ) ) ); };
ok( 'everything that lacks French is found', $texts( $map, array_merge( $names, array( 'title_fr' => '' ) ) ), array( 'The course’s name or description has no French.', 'A slide has no French version.', 'A quiz has texts without French.', 'The choice of paths has texts without French.' ) );
$sl = $slide( 's' );
ok( 'a French picture is enough', $texts( $one( array( 'file_fr' => $sl['file'], 'notes' => 'N' ) + $sl ), $names ), array() );
ok( 'or the same one', $texts( $one( array( 'same' => true ) + $sl ), $names ), array() );
ok( 'notes count once learners see them', $texts( $one( array( 'same' => true, 'notes' => 'N' ) + $sl ), array_merge( $names, array( 'show_notes' => true ) ) ), array( 'Speaker notes that learners see have no French.' ) );
$short = function ( $o ) use ( $one ) { return $one( array( 'id' => 'q', 'type' => 'quiz', 'questions' => array( array_merge( array( 'id' => 'x', 'kind' => 'short', 'text' => 'Q', 'text_fr' => 'Q' ), $o ) ) ) ); };
ok( 'a number needs no French answer', $texts( $short( array( 'answers' => array( '5' ) ) ), $names ), array() );
ok( 'a word does', $texts( $short( array( 'answers' => array( 'five' ) ) ), $names ), array( 'A quiz has texts without French.' ) );
$both = $short( array( 'answers' => array( 'five' ), 'answers_fr' => array( 'cinq' ) ) );
ok( 'both languages are right', array( $texts( $both, $names ), BCL_Course::grade( $both['sets'][0]['items'][0], array( 'x' => 'Cinq' ) )['earned'], BCL_Course::grade( $both['sets'][0]['items'][0], array( 'x' => 'five' ) )['earned'] ), array( array(), 1, 1 ) );
$copy = function ( $fr ) use ( $short ) { return BCL_Course::clean( array( 'copied' => array( 'q|x|answers' => 'five', 'q|x|text' => 'Old', '<b>' => 'x' ) ) + $short( array( 'answers' => array( 'five' ), 'answers_fr' => array( $fr ) ) ) ); };
ok( 'copied English is not French, until it is changed', array( $texts( $copy( 'five' ), $names ), $texts( $copy( 'cinq' ), $names ) ), array( array( 'A quiz has texts without French.' ), array() ) );
ok( 'French answers are not sent out', strpos( json_encode( BCL_Course::public_quiz( $both['sets'][0]['items'][0], false ) ), 'cinq' ), false );
ok( 'YouTube link', BCL_Course::video_embed( 'https://youtu.be/dQw4w9WgXcQ?t=3' ), 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0' );
ok( 'unlisted Vimeo link', BCL_Course::video_embed( 'https://vimeo.com/123456/abcdef12' ), 'https://player.vimeo.com/video/123456?h=abcdef12' );
ok( 'other sites are refused', BCL_Course::video_embed( 'https://evil.example/embed/dQw4w9WgXcQ' ), '' );
echo $fails ? "$fails failed\n" : "All passed\n";
exit( $fails ? 1 : 0 );
