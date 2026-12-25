<?php
/* Rules of Learning courses (paths, quizzes, scores), without a browser or database:  php tests/learning_logic_test.php */
define( 'ABSPATH', '/' );
function sanitize_text_field( $s ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( $s ) ); }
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
ok( 'junk is not a course', BCL_Course::clean( 'x' ), array( 'start' => '', 'sets' => array() ) );
ok( 'YouTube link', BCL_Course::video_embed( 'https://youtu.be/dQw4w9WgXcQ?t=3' ), 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0' );
ok( 'unlisted Vimeo link', BCL_Course::video_embed( 'https://vimeo.com/123456/abcdef12' ), 'https://player.vimeo.com/video/123456?h=abcdef12' );
ok( 'other sites are refused', BCL_Course::video_embed( 'https://evil.example/embed/dQw4w9WgXcQ' ), '' );
echo $fails ? "$fails failed\n" : "All passed\n";
exit( $fails ? 1 : 0 );
