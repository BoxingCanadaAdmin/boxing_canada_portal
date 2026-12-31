<?php
/**
 * The national champions: one row per level and year, with the champion of each weight class. The starting list is
 * content/champions.php (published results; a line that stops PHP and then JSON, so its web address shows nothing), read once.
 * After that the website is the source. Levels that are not verified yet are hidden from visitors (setting hidden_levels).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BCHOF_Champions {

	/** The page of each level. BCHOF_Store::add() keeps members away from these addresses. */
	const PAGES  = array( 'champions' => 'elite', 'champions-u23' => 'u23', 'champions-u19' => 'u19', 'champions-u17' => 'u17' );
	const LEVELS = array( 'elite' => 'Elite', 'u23' => 'U23', 'u19' => 'U19', 'u17' => 'U17' );
	const PROV   = array(
		'BC' => array( 'British Columbia', 'Colombie-Britannique' ),
		'AB' => array( 'Alberta', 'Alberta' ),
		'SK' => array( 'Saskatchewan', 'Saskatchewan' ),
		'MB' => array( 'Manitoba', 'Manitoba' ),
		'ON' => array( 'Ontario', 'Ontario' ),
		'QC' => array( 'Quebec', 'Québec' ),
		'NB' => array( 'New Brunswick', 'Nouveau-Brunswick' ),
		'NS' => array( 'Nova Scotia', 'Nouvelle-Écosse' ),
		'PE' => array( 'Prince Edward Island', 'Île-du-Prince-Édouard' ),
		'NL' => array( 'Newfoundland and Labrador', 'Terre-Neuve-et-Labrador' ),
		'YT' => array( 'Yukon', 'Yukon' ),
		'NT' => array( 'Northwest Territories', 'Territoires du Nord-Ouest' ),
		'NU' => array( 'Nunavut', 'Nunavut' ),
	);

	/* ------------------------------------------------ data */

	public static function table() {
		return 'CREATE TABLE ' . BCHOF_Store::t( 'champions' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			level varchar(20) NOT NULL,
			year int(11) NOT NULL,
			doc longtext NOT NULL,
			rev int(11) NOT NULL DEFAULT 1,
			updated_by varchar(190) NOT NULL DEFAULT '',
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY level_year (level,year)
		) " . $GLOBALS['wpdb']->get_charset_collate() . ';';
	}

	/** Once per website, also when the plugin was already in use before it had champions. */
	public static function load_starting_list() {
		// add_option is false when it was done before, or another request is doing it
		if ( ! add_option( 'bchof_champions_loaded', current_time( 'mysql', true ), '', false ) ) {
			return;
		}
		self::load();
	}

	private static function load( $level = '' ) {
		foreach ( (array) json_decode( (string) preg_replace( '/^.*\n/', '', (string) file_get_contents( BCHOF_DIR . 'content/champions.php' ), 1 ), true ) as $e ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( '' === $level || $level === $e['level'] ) {
				self::save( 0, $e, 0, 'Published results' );   // refuses a year that is already there
			}
		}
	}

	/** U23 came later: websites that had read the starting list before get it too, hidden until someone has checked it. Once per website. */
	public static function add_u23() {
		if ( ! add_option( 'bchof_champions_u23', current_time( 'mysql', true ), '', false ) ) {
			return;
		}
		$hidden = (array) BCHOF_Store::settings()['hidden_levels'];
		if ( ! in_array( 'u23', $hidden, true ) ) {
			BCHOF_Store::save_settings( array( 'hidden_levels' => array_merge( $hidden, array( 'u23' ) ) ) );
		}
		self::load( 'u23' );
	}

	/** Corrections for websites that read the starting list before it was corrected. Changes nothing that someone edited. */
	public static function correct_starting_list() {
		// members whose profile has another name than the results
		$known = array( 'Domenic Filane' => 'domenic-filane-figliomeni', 'Willie DeWitt' => 'willie-de-wit', 'Jackie Callura' => 'jimmy-callura' );
		foreach ( self::all( 'elite' ) as $e ) {
			$n = 0;
			foreach ( $e['doc']['rows'] as $i => $r ) {
				if ( isset( $known[ $r['name'] ] ) && '' === $r['member'] ) {
					$e['doc']['rows'][ $i ]['member'] = $known[ $r['name'] ];
					$n++;
				}
			}
			if ( $n ) {
				self::save( $e['id'], array( 'level' => 'elite', 'year' => $e['year'] ) + $e['doc'], $e['rev'], 'Boxing Canada' );
			}
			foreach ( 2024 === $e['year'] ? $e['doc']['rows'] : array() as $i => $r ) {
				if ( 'm' === $r['sex'] && '50' === $r['kg'] && '' === $r['name'] ) {   // confirmed by Boxing Canada
					$e['doc']['rows'][ $i ] = array( 'name' => 'Elias Siaca', 'prov' => 'QC', 'check' => '' ) + $r;
					self::save( $e['id'], array( 'level' => 'elite', 'year' => 2024 ) + $e['doc'], $e['rev'], 'Boxing Canada' );
				}
			}
		}
	}

	/** The clubs and missing provinces of the Elite champions, found after the starting list. Once per website. */
	public static function add_details() {
		if ( add_option( 'bchof_champions_details', current_time( 'mysql', true ), '', false ) ) {
			self::details( json_decode( (string) preg_replace( '/^.*\n/', '', (string) file_get_contents( BCHOF_DIR . 'content/champions-details.php' ), 1 ), true ), 'Published results' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/** The results that boxingcanada.org already links to (Nationals page) or holds, for years without a link. Once per website. */
	public static function add_results() {
		if ( ! add_option( 'bchof_champions_results', current_time( 'mysql', true ), '', false ) ) {
			return;
		}
		$young = array( 'u23', 'u19', 'u17' );
		$three = array( 'elite', 'u19', 'u17' );
		$list  = array(
			array( 2026, array( 'elite' ), 'https://boxingcanada.org/2026-elite-nationals/' ),
			array( 2026, $young, 'https://docs.google.com/spreadsheets/d/15XldncDOhlw_jMNkbU--SNj_tIZKv4xdzWQmXHBDH3Q/edit?gid=1735202257#gid=1735202257' ),
			array( 2025, array( 'elite' ), 'https://boxingcanada.org/results/2025-elite-nationals-results/' ),
			array( 2025, $young, 'https://docs.google.com/spreadsheets/d/1EdIPVZc46b65_P7JTPmbNVwHYdgAXWr7wyuInCSud7Y/edit?usp=sharing' ),
			array( 2024, array( 'elite', 'u23' ), 'http://amateur-boxing.strefa.pl/Nationalchamps/Canada2024.pdf' ),
			array( 2023, array( 'elite' ), 'https://docs.google.com/spreadsheets/d/1LQ5OajkmdON_aROdMUfvzatTVM27BNRCzLs8ubg7xjQ/edit?usp=sharing' ),
			array( 2019, $three, 'https://boxingcanada.org/wp-content/uploads/2019/05/2019-Canadian-champions-medalists.pdf' ),
			array( 2017, $three, 'https://boxingcanada.org/wp-content/uploads/2017/05/NATIONAUX-2017-MEDALS.pdf' ),
			array( 2016, $three, 'https://boxingcanada.org/wp-content/uploads/2016/04/Medals-table-Nationals.pdf' ),
		);
		foreach ( self::all() as $e ) {
			foreach ( $list as $x ) {
				if ( $x[0] === $e['year'] && in_array( $e['level'], $x[1], true ) && empty( $e['doc']['results'] ) ) {
					self::save( $e['id'], array( 'level' => $e['level'], 'year' => $e['year'], 'results' => $x[2] ) + $e['doc'], $e['rev'], 'Published results' );
				}
			}
		}
	}

	/**
	 * Fills in clubs, provinces and notes: [{ level, year, sex, kg, name, club, prov, check, rename }]. Only where the list has none, and only for
	 * a champion who is still there under that name, so nothing that someone wrote is replaced.
	 *
	 * @return array|WP_Error { changed: champions, unknown: [champions that are not in the list] }
	 */
	public static function details( $list, $by ) {
		$todo = array();
		foreach ( array_slice( is_array( $list ) ? $list : array(), 0, 5000 ) as $x ) {
			if ( ! is_array( $x ) || ! isset( $x['level'], $x['year'], $x['sex'], $x['kg'], $x['name'] ) || array_filter( $x, 'is_array' ) ) {
				return new WP_Error( 'file', 'This is not a file with details of champions.', array( 'status' => 400 ) );
			}
			$todo[ $x['level'] . (int) $x['year'] ][ $x['sex'] . self::kg( $x['kg'] ) . self::plain( $x['name'] ) ] = $x;
		}
		if ( ! $todo ) {
			return new WP_Error( 'file', 'This is not a file with details of champions.', array( 'status' => 400 ) );
		}
		$changed = 0;
		foreach ( self::all() as $e ) {
			$mine = $todo[ $e['level'] . $e['year'] ] ?? array();
			$n    = 0;
			foreach ( $mine ? $e['doc']['rows'] : array() as $i => $r ) {
				$k = $r['sex'] . $r['kg'] . self::plain( $r['name'] );
				if ( ! isset( $mine[ $k ] ) ) {
					continue;
				}
				$x   = $mine[ $k ];
				$new = $r + array( 'club' => '' );
				foreach ( array( 'club', 'prov' ) as $f ) {
					$new[ $f ] = '' === $new[ $f ] ? (string) ( $x[ $f ] ?? '' ) : $new[ $f ];
				}
				$new['name'] = (string) ( $x['rename'] ?? '' ) ?: $r['name'];
				$note        = (string) ( $x['check'] ?? '' );
				// a note about a province is of no use when someone had filled it in already
				if ( '' !== $note && ( '' === $r['prov'] || ! isset( $x['prov'] ) ) && false === strpos( $r['check'], $note ) ) {
					$new['check'] = implode( '; ', array_filter( array( $r['check'], $note ) ) );
				}
				unset( $todo[ $e['level'] . $e['year'] ][ $k ] );
				if ( $new !== $r + array( 'club' => '' ) ) {
					$e['doc']['rows'][ $i ] = $new;
					$n++;
				}
			}
			if ( $n && ! is_wp_error( self::save( $e['id'], array( 'level' => $e['level'], 'year' => $e['year'] ) + $e['doc'], $e['rev'], $by ) ) ) {
				$changed += $n;
			}
		}
		$unknown = array();
		foreach ( $todo as $left ) {
			foreach ( $left as $x ) {
				$unknown[] = self::text( $x['name'], 150 ) . ' (' . (int) $x['year'] . ')';
			}
		}
		return array( 'changed' => $changed, 'unknown' => $unknown );
	}

	private static function row( $r ) {
		return $r ? array( 'id' => (int) $r->id, 'level' => $r->level, 'year' => (int) $r->year, 'rev' => (int) $r->rev, 'updated_by' => $r->updated_by, 'updated_at' => $r->updated_at . 'Z', 'doc' => json_decode( $r->doc, true ) ) : null;
	}

	/** The newest year first. */
	public static function all( $level = '' ) {
		global $wpdb;
		$where = isset( self::LEVELS[ $level ] ) ? $wpdb->prepare( ' WHERE level = %s', $level ) : '';
		return array_map( array( __CLASS__, 'row' ), (array) $wpdb->get_results( 'SELECT * FROM ' . BCHOF_Store::t( 'champions' ) . $where . ' ORDER BY year DESC' ) ); // phpcs:ignore
	}

	public static function by_id( $id ) {
		global $wpdb;
		return self::row( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . BCHOF_Store::t( 'champions' ) . ' WHERE id = %d', $id ) ) ); // phpcs:ignore
	}

	public static function hidden( $level ) {
		return in_array( $level, (array) BCHOF_Store::settings()['hidden_levels'], true );
	}

	/** Who runs the Hall of Fame sees hidden levels too, except when viewing the Portal as someone else. */
	public static function may_see( $level ) {
		return ! self::hidden( $level ) || ( ! isset( $_GET['view_as'] ) && BCHOF_Access::manages() ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/** The levels that have champions and that this person may see. */
	private static function levels() {
		global $wpdb;
		$levels = array_filter( self::LEVELS, array( __CLASS__, 'may_see' ), ARRAY_FILTER_USE_KEY );
		return array_intersect_key( $levels, array_flip( (array) $wpdb->get_col( 'SELECT DISTINCT level FROM ' . BCHOF_Store::t( 'champions' ) ) ) ); // phpcs:ignore
	}

	/** What the management screens list. */
	public static function summary() {
		return array_map( function ( $e ) {
			return array( 'id' => $e['id'], 'level' => $e['level'], 'year' => $e['year'], 'place' => $e['doc']['place'], 'n' => count( array_filter( array_column( $e['doc']['rows'], 'name' ) ) ), 'check' => count( array_filter( array_column( $e['doc']['rows'], 'check' ) ) ) );
		}, self::all() );
	}

	/** '54', '+81' or '63.5' from what people write: 54kg, 81+, 63,5 kg. Empty when it isn't a weight. */
	private static function kg( $s ) {
		$s = str_replace( ',', '.', preg_replace( '/\s|kg/i', '', (string) $s ) );
		return preg_match( '/^(\+?)(\d{2,3}(?:\.\d)?)(\+?)$/', $s, $x ) ? ( $x[1] . $x[3] ? '+' : '' ) . preg_replace( '/\.0$/', '', $x[2] ) : '';
	}

	private static function text( $s, $max ) {
		return mb_substr( trim( sanitize_text_field( is_scalar( $s ) ? (string) $s : '' ) ), 0, $max );
	}

	/** @return array|WP_Error { place, place_fr, dates, dates_fr, results (web address), rows: [{ sex, kg, name, prov, club, member, check }] }: men first, lightest first */
	private static function clean( $in ) {
		$d = array();
		foreach ( array( 'place', 'place_fr', 'dates', 'dates_fr' ) as $k ) {
			$d[ $k ] = self::text( $in[ $k ] ?? '', 150 );
		}
		$link         = self::text( $in['results'] ?? '', 1001 );
		$d['results'] = BCHOF_Member::url( $link );
		if ( '' !== $link && '' === $d['results'] ) {
			return new WP_Error( 'results', 'The link to the results is not a web address. Copy it from the address bar of the page with the results.', array( 'status' => 400 ) );
		}
		$rows = array();
		foreach ( array_slice( (array) ( $in['rows'] ?? array() ), 0, 200 ) as $r ) {
			$r    = (array) $r;
			$name = self::text( $r['name'] ?? '', 150 );
			$kg   = self::kg( $r['kg'] ?? '' );
			if ( '' === $name && '' === trim( (string) ( $r['kg'] ?? '' ) ) ) {
				continue;
			}
			if ( '' === $kg ) {
				return new WP_Error( 'kg', 'Write the weight class of every champion, such as 54 or +81.', array( 'status' => 400 ) );
			}
			$prov   = strtoupper( self::text( $r['prov'] ?? '', 5 ) );
			$rows[] = array(
				'sex'    => 'w' === ( $r['sex'] ?? '' ) ? 'w' : 'm',
				'kg'     => $kg,
				'name'   => $name,
				'prov'   => '' !== $name && isset( self::PROV[ $prov ] ) ? $prov : '',
				'club'   => '' !== $name ? self::text( $r['club'] ?? '', 150 ) : '',
				'member' => sanitize_title( self::text( $r['member'] ?? '', 150 ) ),
				'check'  => self::text( $r['check'] ?? '', 500 ),
			);
		}
		usort( $rows, function ( $a, $b ) {
			return self::weight( $a ) <=> self::weight( $b );
		} );
		$d['rows'] = $rows;
		return $d;
	}

	/** For the order: +81 comes after 81. */
	private static function weight( $r ) {
		return ( 'w' === $r['sex'] ? 1000 : 0 ) + (float) ltrim( $r['kg'], '+' ) + ( '+' === $r['kg'][0] ? .05 : 0 );
	}

	/** Adds a year (id 0) or saves one. Refuses when someone else saved in the meantime. */
	public static function save( $id, $in, $rev, $by ) {
		global $wpdb;
		$level = (string) ( $in['level'] ?? '' );
		$year  = (int) ( $in['year'] ?? 0 );
		if ( ! isset( self::LEVELS[ $level ] ) || $year < 1880 || $year > (int) gmdate( 'Y' ) + 1 ) {
			return new WP_Error( 'year', 'Write the year of the championships.', array( 'status' => 400 ) );
		}
		$doc = self::clean( $in );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		$twin = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . BCHOF_Store::t( 'champions' ) . ' WHERE level = %s AND year = %d', $level, $year ) ); // phpcs:ignore
		if ( $twin && $twin !== (int) $id ) {
			return new WP_Error( 'twin', 'This year is already in the list. Open it there.', array( 'status' => 409 ) );
		}
		$cols = array( 'level' => $level, 'year' => $year, 'doc' => wp_json_encode( $doc ), 'rev' => (int) $rev + 1, 'updated_by' => $by, 'updated_at' => current_time( 'mysql', true ) );
		if ( ! $id ) {
			return $wpdb->insert( BCHOF_Store::t( 'champions' ), $cols ) ? self::by_id( $wpdb->insert_id ) : new WP_Error( 'twin', 'This year is already in the list. Open it there.', array( 'status' => 409 ) );
		}
		if ( ! $wpdb->update( BCHOF_Store::t( 'champions' ), $cols, array( 'id' => $id, 'rev' => (int) $rev ) ) ) {
			return new WP_Error( 'late', 'Someone else changed this year in the meantime. Reload the page to see their version.', array( 'status' => 409 ) );
		}
		return self::by_id( $id );
	}

	public static function remove( $id ) {
		global $wpdb;
		$wpdb->delete( BCHOF_Store::t( 'champions' ), array( 'id' => (int) $id ) );
	}

	/** For other websites and programs: without the notes and the hidden levels. */
	public static function open() {
		return array_map( function ( $e ) {
			$d         = $e['doc'];
			$d['rows'] = array_map( function ( $r ) {
				return array( 'division' => 'w' === $r['sex'] ? 'women' : 'men', 'weight' => $r['kg'], 'name' => $r['name'], 'province' => $r['prov'], 'club' => $r['club'] ?? '' );
			}, $d['rows'] );
			return array( 'level' => $e['level'], 'year' => $e['year'] ) + $d;
		}, array_values( array_filter( self::all(), function ( $e ) {
			return ! self::hidden( $e['level'] );
		} ) ) );
	}

	/* ------------------------------------------------ the public page */

	/** The switch between the members, the champions and the awards. Empty when there is nothing to switch to, and in the Portal, where each is a section. */
	public static function tabs( $on, $url ) {
		$levels = self::levels();
		$tabs   = array( '' => 'Members' );
		if ( $levels && ! BCHOF_Page::apart( 'CHAMPS' ) ) {
			$tabs[ array_search( key( $levels ), self::PAGES, true ) ] = 'National champions';
		}
		if ( BCHOF_Awards::any() && ! BCHOF_Page::apart( 'AWARDS' ) ) {
			$tabs[ BCHOF_Awards::PAGE ] = 'Awards';
		}
		$part = function ( $slug ) {
			return isset( self::PAGES[ $slug ] ) ? 'champions' : $slug;
		};
		if ( count( $tabs ) < 2 || ! in_array( $part( $on ), array_map( $part, array_keys( $tabs ) ), true ) ) {
			return '';
		}
		$out = '<nav class="bchof-tabs" data-bcu="sections" aria-label="' . esc_attr( BCHOF_Text::t( 'Hall of Fame' ) ) . '">';
		foreach ( $tabs as $slug => $label ) {
			$out .= '<a href="' . $url( $slug ) . '"' . ( $part( $slug ) === $part( $on ) ? ' aria-current="page"' : '' ) . '>' . esc_html( BCHOF_Text::t( $label ) ) . '</a>';
		}
		return $out . '</nav>';
	}

	public static function kg_text( $kg ) {
		return ( 'fr' === BCHOF_Text::lang() ? str_replace( '.', ',', $kg ) : $kg ) . ' kg';
	}

	public static function title( $slug ) {
		return BCHOF_Text::t( 'National champions' ) . ', ' . BCHOF_Text::t( self::LEVELS[ self::PAGES[ $slug ] ] );
	}

	/** Finds the profile of someone in the Hall of Fame: function ( name, slug when it is known ), '' when there is none. */
	public static function profiles() {
		$slugs = array();
		$names = array();
		foreach ( BCHOF_Store::all() as $m ) {
			$slugs[ $m['slug'] ] = true;
			$names[ self::plain( $m['card']['first'] . ' ' . $m['card']['last'] ) ] = $m['slug'];
		}
		return function ( $name, $slug = '', $by_name = true ) use ( $slugs, $names ) {
			return $slug && isset( $slugs[ $slug ] ) ? $slug : ( $by_name ? ( $names[ self::plain( $name ) ] ?? '' ) : '' );
		};
	}

	public static function plain( $s ) {
		return strtolower( remove_accents( str_replace( array( '’', "'", '-', '.' ), array( '', '', ' ', '' ), $s ) ) );
	}

	/** Every year of one level. hof.js shows one year at a time, adds the search, and draws the timeline and the most decorated champions. $manage: address of the management, or empty. */
	public static function html( $slug, $url, $heading, $manage = '' ) {
		$t     = function ( $s, $v = array() ) {
			return esc_html( BCHOF_Text::t( $s, $v ) );
		};
		$fr    = 'fr' === BCHOF_Text::lang();
		$level = self::PAGES[ $slug ];
		$all   = self::all( $level );
		$out   = self::tabs( $slug, $url ) . '<div class="bchof-top"><h1' . ( $heading ? ' data-bcu="hide"' : ' class="bchof-sr"' ) . '>' . $t( 'National champions' ) . '</h1>';
		$out  .= '<div class="bchof-bar"><nav class="bchof-seg" data-bcu="choice" data-bcu-label="' . esc_attr( BCHOF_Text::t( 'Category' ) ) . '" aria-label="' . esc_attr( BCHOF_Text::t( 'Category' ) ) . '">';
		foreach ( self::levels() as $k => $label ) {
			$out .= '<a href="' . $url( array_search( $k, self::PAGES, true ) ) . '"' . ( $k === $level ? ' aria-current="page"' : '' ) . '>' . $t( $label ) . '</a>';
		}
		$out .= '</nav>' . ( $manage ? '<a class="bchof-btn bchof-manage" data-bcu="more" data-bcu-text="' . esc_attr( BCHOF_Text::t( 'Manage the champions' ) ) . '" href="' . esc_url( $manage ) . '" aria-label="' . esc_attr( BCHOF_Text::t( 'Manage the champions' ) ) . '"><span class="bchof-wide">' . $t( 'Manage the champions' ) . '</span><span class="bchof-narrow">' . $t( 'Manage' ) . '</span></a>' : '' ) . '</div>';
		$old  = array( 'u19' => 'U19 was called Youth before.', 'u17' => 'U17 was called Junior before.' );
		$out .= ( isset( $old[ $level ] ) ? '<p class="bchof-small">' . $t( $old[ $level ] ) . '</p>' : '' ) . ( self::hidden( $level ) ? '<p class="bchof-err">' . $t( 'Hidden: only the people who manage the Hall of Fame see this page.' ) . '</p>' : '' ) . '</div>';

		// a champion who is in the Hall of Fame: a link to the profile
		$link = self::profiles();
		$kgs  = array( 'm' => array(), 'w' => array() );
		$body = '';
		foreach ( $all as $e ) {
			$d     = $e['doc'];
			$where = array_filter( array( $fr && $d['place_fr'] ? $d['place_fr'] : $d['place'], $fr && $d['dates_fr'] ? $d['dates_fr'] : $d['dates'] ) );
			$body .= '<section class="bchof-champs" id="y' . $e['year'] . '" data-year="' . $e['year'] . '"><h2>' . $e['year'] . '</h2>' . ( $where ? '<p class="bchof-where">' . esc_html( implode( $fr ? ', ' : ' · ', $where ) ) . '</p>' : '' ) . ( empty( $d['results'] ) ? '' : '<p class="bchof-results"><a href="' . esc_url( $d['results'] ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr( BCHOF_Text::t( 'Opens in a new tab' ) ) . '">' . $t( 'Published results' ) . '<span class="bchof-sr"> ' . $e['year'] . '</span></a></p>' ) . '<div class="bchof-two">';
			foreach ( array( 'm' => 'Men', 'w' => 'Women' ) as $sex => $label ) {
				$rows = array_filter( $d['rows'], function ( $r ) use ( $sex ) {
					return $sex === $r['sex'];
				} );
				if ( ! $rows ) {
					continue;
				}
				$body .= '<div><h3>' . $t( $label ) . '</h3><ul>';
				foreach ( $rows as $r ) {
					$kgs[ $sex ][ $r['kg'] ] = self::weight( $r );
					$who = '' === $r['name'] ? '<em>' . $t( 'Uncontested' ) . '</em>' : esc_html( $r['name'] );
					$m   = $link( $r['name'], $r['member'], 'elite' === $level );
					if ( $m ) {
						$who = '<a href="' . $url( $m ) . '" title="' . esc_attr( BCHOF_Text::t( 'In the Hall of Fame' ) ) . '">' . $who . '</a>';
					}
					$p     = self::PROV[ $r['prov'] ] ?? null;
					$body .= '<li data-name="' . esc_attr( self::plain( $r['name'] ) ) . '" data-kg="' . $sex . esc_attr( $r['kg'] ) . '"><span class="bchof-yr">' . $e['year'] . '</span><span class="bchof-kg"><i>' . $t( $label ) . ' </i>' . esc_html( self::kg_text( $r['kg'] ) ) . '</span><strong>' . $who . '</strong><span class="bchof-prov">' . ( $p ? '<abbr title="' . esc_attr( $p[ $fr ? 1 : 0 ] ) . '">' . $r['prov'] . '</abbr>' : '' ) . '</span>' . ( empty( $r['club'] ) ? '' : '<span class="bchof-club">' . esc_html( $r['club'] ) . '</span>' ) . '</li>';
				}
				$body .= '</ul></div>';
			}
			$body .= '</div></section>';
		}

		$words = array();
		foreach ( array( 'Men', 'Women', 'All', 'Choose one or more weight classes.', 'This weight class', 'Years when this class didn’t exist: the closest class, lighter where possible', 'In the Hall of Fame', 'Timeline', 'Weight class', 'Most decorated', 'Overall', 'All weight classes', 'Classes that replaced one another over the years share one list. Overall counts every title in every class.', '1 title', '{n} titles', 'Show all {n}', 'Show fewer' ) as $s ) {
			$words[ $s ] = BCHOF_Text::t( $s );
		}
		$out .= '<form class="bchof-find" data-champions role="search" hidden data-level="' . $level . '" data-t="' . esc_attr( wp_json_encode( $words ) ) . '"><div class="bchof-seg bchof-views" data-bcu="choice" data-bcu-label="' . esc_attr( BCHOF_Text::t( 'View' ) ) . '" role="group" aria-label="' . esc_attr( BCHOF_Text::t( 'View' ) ) . '"><button type="button" aria-pressed="true">' . $t( 'List' ) . '</button><button type="button" aria-pressed="false">' . $t( 'Timeline' ) . '</button><button type="button" aria-pressed="false">' . $t( 'Most decorated' ) . '</button></div><label data-bcu="choice" data-bcu-label="' . esc_attr( BCHOF_Text::t( 'Year' ) ) . '"><span>' . $t( 'Year' ) . '</span><select name="year"><option value="">' . $t( 'Any year' ) . '</option>';
		foreach ( $all as $e ) {
			$out .= '<option>' . $e['year'] . '</option>';
		}
		$out .= '</select></label><label data-bcu="choice" data-bcu-label="' . esc_attr( BCHOF_Text::t( 'Weight class' ) ) . '"><span>' . $t( 'Weight class' ) . '</span><select name="kg"><option value="" data-bcu-short="' . ( $fr ? 'Tous kg' : 'All kg' ) . '">' . $t( 'All weight classes' ) . '</option>';
		foreach ( array( 'm' => 'Men', 'w' => 'Women' ) as $sex => $label ) {
			asort( $kgs[ $sex ] );
			$out .= $kgs[ $sex ] ? '<optgroup label="' . esc_attr( BCHOF_Text::t( $label ) ) . '">' : '';
			foreach ( array_keys( $kgs[ $sex ] ) as $kg ) {
				$out .= '<option value="' . $sex . esc_attr( $kg ) . '">' . $t( $label ) . ' ' . esc_html( self::kg_text( (string) $kg ) ) . '</option>';
			}
			$out .= $kgs[ $sex ] ? '</optgroup>' : '';
		}
		$out .= '</select></label><label class="bchof-q" data-bcu="open" data-bcu-label="' . esc_attr( BCHOF_Text::t( 'Search by name' ) ) . '"><span>' . $t( 'Search by name' ) . '</span><input type="search" name="q" autocomplete="off"></label><p class="bchof-count" role="status" data-one="' . esc_attr( BCHOF_Text::t( '1 title' ) ) . '" data-many="' . esc_attr( BCHOF_Text::t( '{n} titles' ) ) . '"></p></form>';
		return $out . $body . '<div class="bchof-none"' . ( $all ? ' hidden' : '' ) . '><p>' . $t( 'No champion matches.' ) . '</p>' . ( $all ? '<button type="button" class="bchof-btn">' . $t( 'Show the latest champions' ) . '</button>' : '' ) . '</div>';
	}
}
