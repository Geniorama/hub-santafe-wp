<?php
/**
 * Plugin Name:       Hub Santa Fe — Widgets (El Deportivo)
 * Description:        Próximo partido, tabla Liga BetPlay y resultados de cualquier equipo, más la fase final de copa (llave, resultados por fase, próximos, grupos, goleadores y palmarés). Datos de TheSportsDB (gratis, temporada actual, con caché).
 * Version:           2.2.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            El Deportivo
 * License:           GPLv2 or later
 * Text Domain:       hub-santa-fe
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'SF_VERSION', '2.2.0' );

/* ============================================================
 * 1) CONFIG
 * ============================================================ */
function sf_key()       { $k = trim( (string) get_option( 'sf_key', '123' ) ); return $k !== '' ? $k : '123'; }
function sf_base()      { return 'https://www.thesportsdb.com/api/v1/json/' . rawurlencode( sf_key() ); }

/* ------------------------------------------------------------
 * Equipos soportados por los shortcodes (parámetro equipo="…").
 * 'match' = fragmentos de nombre (minúsculas, sin tildes tolerado)
 * para detectar al equipo en los partidos/tabla de la API.
 * 'theme' = clase de color: red (Santa Fe) | blue (Millonarios) | green (Nacional)
 *           | green-dark (Deportivo Cali) | red-dim (Independiente Medellín)
 *           | red-blue (Junior de Barranquilla, rojo con acento azul)
 *           | scarlet (América de Cali, rojo escarlata).
 * ------------------------------------------------------------ */
function sf_teams() {
	return apply_filters( 'sf_teams', array(
		'santafe'     => array( 'label' => 'Independiente Santa Fe', 'id' => 137621, 'league' => 4497, 'theme' => 'red',        'match' => array( 'santa fe' ) ),
		'millonarios' => array( 'label' => 'Millonarios',            'id' => 137617, 'league' => 4497, 'theme' => 'blue',       'match' => array( 'millonarios' ) ),
		'nacional'    => array( 'label' => 'Atlético Nacional',      'id' => 137607, 'league' => 4497, 'theme' => 'green',      'match' => array( 'atletico nacional', 'atlético nacional' ) ),
		'cali'        => array( 'label' => 'Deportivo Cali',         'id' => 137610, 'league' => 4497, 'theme' => 'green-dark', 'match' => array( 'deportivo cali' ) ),
		'medellin'    => array( 'label' => 'Independiente Medellín', 'id' => 137613, 'league' => 4497, 'theme' => 'red-dim',    'match' => array( 'medellin', 'medellín' ) ),
		'junior'      => array( 'label' => 'Junior de Barranquilla', 'id' => 137615, 'league' => 4497, 'theme' => 'red-blue',   'match' => array( 'junior' ) ),
		'america'     => array( 'label' => 'América de Cali',        'id' => 137604, 'league' => 4497, 'theme' => 'scarlet',    'match' => array( 'america', 'américa' ) ),
	) );
}
/** Fija el equipo activo para el render actual (por el atributo equipo="…"). */
function sf_set_team( $slug ) {
	$teams = sf_teams();
	$slug  = strtolower( trim( (string) $slug ) );
	// Alias tolerantes: "santa-fe", "santa fe", "atletico nacional", etc.
	$aliases = array( 'santa-fe' => 'santafe', 'santa fe' => 'santafe', 'independiente santa fe' => 'santafe',
		'millos' => 'millonarios', 'atletico nacional' => 'nacional', 'atlético nacional' => 'nacional', 'atl nacional' => 'nacional',
		'deportivo cali' => 'cali', 'deportivo-cali' => 'cali', 'depor' => 'cali', 'dcali' => 'cali',
		'medellín' => 'medellin', 'independiente medellin' => 'medellin', 'independiente medellín' => 'medellin',
		'dim' => 'medellin', 'poderoso' => 'medellin',
		'atletico junior' => 'junior', 'atlético junior' => 'junior', 'junior de barranquilla' => 'junior',
		'junior-barranquilla' => 'junior', 'barranquilla' => 'junior', 'tiburones' => 'junior',
		'américa' => 'america', 'america de cali' => 'america', 'américa de cali' => 'america',
		'america-de-cali' => 'america', 'américa-de-cali' => 'america', 'americadecali' => 'america',
		'escarlatas' => 'america', 'diablos rojos' => 'america', 'la mechita' => 'america' );
	if ( isset( $aliases[ $slug ] ) ) { $slug = $aliases[ $slug ]; }
	$GLOBALS['sf_current'] = isset( $teams[ $slug ] ) ? $slug : 'santafe';
}
/** Datos del equipo activo. */
function sf_team() {
	$teams = sf_teams();
	$slug  = $GLOBALS['sf_current'] ?? 'santafe';
	return $teams[ $slug ] ?? reset( $teams );
}
/** ¿El equipo activo es Santa Fe? (para respetar los ajustes clásicos del admin). */
function sf_is_default_team() { return ( $GLOBALS['sf_current'] ?? 'santafe' ) === 'santafe'; }
/** Clase CSS del contenedor con el tema de color del equipo activo. */
function sf_theme_class() { return 'sfh sfh--' . sanitize_html_class( sf_team()['theme'] ); }

function sf_team_id()   { $t = sf_team(); return sf_is_default_team() ? (int) get_option( 'sf_team', $t['id'] ) : (int) $t['id']; }
function sf_league_id() { $t = sf_team(); return sf_is_default_team() ? (int) get_option( 'sf_league', $t['league'] ) : (int) $t['league']; }
/** Ligas a escanear para próximo/resultados (incluye internacionales si las agregas). */
function sf_leagues() {
	$ids = array( sf_league_id() );
	foreach ( explode( ',', (string) get_option( 'sf_leagues_extra', '' ) ) as $x ) {
		$x = (int) trim( $x );
		if ( $x > 0 && ! in_array( $x, $ids, true ) ) { $ids[] = $x; }
	}
	return $ids;
}

/* ------------------------------------------------------------
 * Migración 1.x (API-Football) → 2.x (TheSportsDB).
 * La 1.x guardaba IDs de API-Football (liga 239, equipo 1137) que en
 * TheSportsDB no existen: la API responde vacío y los widgets muestran
 * «No hay partidos suficientes…». Se corrigen una sola vez. En TheSportsDB
 * las ligas van de 4 cifras (4497) y los equipos de 6 (137621).
 * ------------------------------------------------------------ */
function sf_maybe_upgrade() {
	if ( get_option( 'sf_db_version' ) === SF_VERSION ) { return; }
	if ( (int) get_option( 'sf_league', 0 ) < 4000 )  { update_option( 'sf_league', 4497 ); }
	if ( (int) get_option( 'sf_team', 0 ) < 100000 )  { update_option( 'sf_team', 137621 ); }
	delete_option( 'sf_cache_days' ); // Sobrante de la 1.x.
	sf_flush_cache();
	update_option( 'sf_db_version', SF_VERSION );
}
add_action( 'init', 'sf_maybe_upgrade', 1 );

/* ============================================================
 * 2) CLIENTE TheSportsDB (servidor + caché)
 * ============================================================ */
/** Borra todas las respuestas cacheadas de la API. */
function sf_flush_cache() {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_sf\_%' OR option_name LIKE '_transient_timeout_sf\_%'" );
	wp_cache_flush();
}
/**
 * GET a la API con caché. $bucket permite guardar la misma URL en dos cachés
 * distintas (p. ej. la copia «live», con TTL corto, de los partidos de hoy).
 */
function sf_api_get( $path, $ttl_seconds, $use_cache = true, $bucket = '' ) {
	$ck = 'sf_' . md5( $path . ( $bucket !== '' ? '|' . $bucket : '' ) );
	if ( $use_cache ) { $cached = get_transient( $ck ); if ( $cached !== false ) { return $cached; } }
	$res = wp_remote_get( sf_base() . $path, array( 'timeout' => 15 ) );
	if ( is_wp_error( $res ) ) { return $res; }
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code !== 200 || ! is_array( $body ) ) { return new WP_Error( 'sf_http', sprintf( __( 'Error de la API (HTTP %d).', 'hub-santa-fe' ), $code ) ); }
	if ( $use_cache ) { set_transient( $ck, $body, $ttl_seconds ); }
	return $body;
}
function sf_ttl() { return max( 1, (int) get_option( 'sf_cache_hours', 3 ) ) * HOUR_IN_SECONDS; }

/** Eventos de una liga: $when = 'next' | 'past'. */
function sf_league_events( $league, $when ) {
	$ep = ( $when === 'past' ) ? 'eventspastleague.php?id=' : 'eventsnextleague.php?id=';
	$d = sf_api_get( '/' . $ep . (int) $league, sf_ttl() );
	if ( is_wp_error( $d ) ) { return array(); }
	return $d['events'] ?? array();
}
/** ¿La tabla tiene datos reales (algún equipo con partidos jugados)? */
function sf_table_meaningful( $d ) {
	$rows = ( ! is_wp_error( $d ) && is_array( $d ) ) ? ( $d['table'] ?? null ) : null;
	if ( empty( $rows ) || ! is_array( $rows ) ) { return false; }
	foreach ( $rows as $r ) { if ( (int) ( $r['intPlayed'] ?? 0 ) > 0 ) { return true; } }
	return false;
}
/** Tabla: torneo en curso (fecha a fecha); si no, la oficial; si no, calculada. */
function sf_get_table() {
	$L = sf_league_id();
	// 1) Torneo en curso, calculado fecha a fecha. Va primero porque la tabla
	//    oficial sigue devolviendo el torneo anterior durante semanas después
	//    de que arranca el nuevo semestre (Apertura ↔ Finalización).
	$live = sf_table_from_rounds();
	if ( ! empty( $live['rows'] ) ) { return $live; }
	// 2) Tabla oficial vigente (si la liga está cubierta).
	$cur = sf_api_get( '/lookuptable.php?l=' . $L, sf_ttl() );
	if ( sf_table_meaningful( $cur ) ) {
		return array( 'rows' => $cur['table'], 'season' => '', 'final' => false, 'round' => 0 );
	}
	// 3) Respaldo gratis: calcular la tabla desde los partidos jugados.
	return sf_compute_table();
}

/** Semestre ("2026-1" = Apertura, "2026-2" = Finalización) de una marca de tiempo. */
function sf_sem_of( $ts ) { return wp_date( 'Y', $ts ) . '-' . ( (int) wp_date( 'n', $ts ) <= 6 ? '1' : '2' ); }
function sf_sem_now() { return sf_sem_of( time() ); }

/**
 * Fecha (jornada) y temporada del torneo que se está jugando ahora mismo.
 * Se lee de los partidos próximos/recientes de la liga, que sí están al día.
 * Devuelve round = 0 si no hay actividad en el semestre actual (entre torneos).
 */
function sf_league_pulse( $league ) {
	$sem = sf_sem_now();
	$round = 0; $season = '';
	foreach ( array( 'past', 'next' ) as $when ) {
		foreach ( sf_league_events( $league, $when ) as $ev ) {
			if ( (int) ( $ev['idLeague'] ?? 0 ) !== (int) $league ) { continue; }
			$ts = sf_ev_ts( $ev );
			if ( ! $ts || sf_sem_of( $ts ) !== $sem ) { continue; }
			$round = max( $round, (int) ( $ev['intRound'] ?? 0 ) );
			if ( $season === '' ) { $season = (string) ( $ev['strSeason'] ?? '' ); }
		}
	}
	return array( 'round' => $round, 'season' => $season );
}

/**
 * Tabla del torneo en curso, sumando fecha por fecha (eventsround.php).
 * A diferencia de eventsseason.php, este endpoint no viene recortado con la
 * key gratuita, así que devuelve los 20 equipos y no solo unos pocos.
 */
function sf_table_from_rounds() {
	$vacia = array( 'rows' => array(), 'season' => '', 'final' => false, 'round' => 0 );
	$L     = sf_league_id();
	$pulse = sf_league_pulse( $L );
	if ( $pulse['round'] < 1 ) { return $vacia; } // Sin torneo en curso: que decida el respaldo.

	$sem    = sf_sem_now();
	$season = $pulse['season'] !== '' ? $pulse['season'] : (string) wp_date( 'Y' );
	$max    = min( $pulse['round'], 40 ); // Tope de seguridad para el número de peticiones.

	$T = array(); $jugados = 0; $ultima = 0;
	for ( $r = 1; $r <= $max; $r++ ) {
		$d = sf_api_get( '/eventsround.php?id=' . $L . '&r=' . $r . '&s=' . rawurlencode( $season ), sf_ttl() );
		if ( is_wp_error( $d ) || empty( $d['events'] ) ) { continue; }
		foreach ( $d['events'] as $ev ) {
			if ( (int) ( $ev['idLeague'] ?? 0 ) !== $L || ! sf_ev_finished( $ev ) ) { continue; }
			$ts = sf_ev_ts( $ev );
			// La misma fecha nº N existe en Apertura y en Finalización: filtra por semestre.
			if ( ! $ts || sf_sem_of( $ts ) !== $sem ) { continue; }
			$hs = (int) $ev['intHomeScore']; $as = (int) $ev['intAwayScore'];
			sf_acc( $T, (int) ( $ev['idHomeTeam'] ?? 0 ), $ev['strHomeTeam'] ?? '', $ev['strHomeTeamBadge'] ?? '', $hs, $as );
			sf_acc( $T, (int) ( $ev['idAwayTeam'] ?? 0 ), $ev['strAwayTeam'] ?? '', $ev['strAwayTeamBadge'] ?? '', $as, $hs );
			$jugados++; $ultima = max( $ultima, $r );
		}
	}
	if ( ! $jugados ) { return $vacia; }
	return array( 'rows' => sf_rank_rows( $T ), 'season' => $sem, 'final' => false, 'round' => $ultima );
}

/**
 * Partidos del equipo activo alrededor de la fecha en curso, leídos fecha a fecha.
 * Complementa a eventsnextleague/eventspastleague, que con la key gratuita
 * devuelven un único partido de toda la liga (casi nunca el que nos interesa).
 * $back / $ahead = cuántas fechas mirar hacia atrás y hacia adelante.
 */
function sf_team_round_events( $back = 0, $ahead = 0 ) {
	$L     = sf_league_id();
	$pulse = sf_league_pulse( $L );
	if ( $pulse['round'] < 1 ) { return array(); }

	$season = $pulse['season'] !== '' ? $pulse['season'] : (string) wp_date( 'Y' );
	$sem    = sf_sem_now();
	$from   = max( 1,  $pulse['round'] - max( 0, (int) $back ) );
	$to     = min( 40, $pulse['round'] + max( 0, (int) $ahead ) );

	$out = array();
	for ( $r = $from; $r <= $to; $r++ ) {
		$d = sf_api_get( '/eventsround.php?id=' . $L . '&r=' . $r . '&s=' . rawurlencode( $season ), sf_ttl() );
		if ( is_wp_error( $d ) || empty( $d['events'] ) ) { continue; }
		foreach ( $d['events'] as $ev ) {
			if ( (int) ( $ev['idLeague'] ?? 0 ) !== $L || ! sf_is_sf_ev( $ev ) ) { continue; }
			$ts = sf_ev_ts( $ev );
			if ( ! $ts || sf_sem_of( $ts ) !== $sem ) { continue; }
			$out[ $ev['idEvent'] ?? wp_rand() ] = $ev;
		}
	}
	return $out;
}

/** Acumula un partido en la tabla calculada. */
function sf_acc( &$T, $id, $name, $badge, $gf, $ga ) {
	$key = $id > 0 ? 'i' . $id : 'n' . md5( strtolower( $name ) );
	if ( ! isset( $T[ $key ] ) ) { $T[ $key ] = array( 'id' => $id, 'name' => $name, 'badge' => $badge, 'pj' => 0, 'pts' => 0, 'gf' => 0, 'ga' => 0 ); }
	$T[ $key ]['pj']++; $T[ $key ]['gf'] += $gf; $T[ $key ]['ga'] += $ga;
	if ( $gf > $ga ) { $T[ $key ]['pts'] += 3; } elseif ( $gf === $ga ) { $T[ $key ]['pts'] += 1; }
	if ( $badge && empty( $T[ $key ]['badge'] ) ) { $T[ $key ]['badge'] = $badge; }
}

/** "2026-1" → "Apertura 2026"; "2026-2" → "Finalización 2026". */
function sf_sem_label( $sem ) {
	if ( preg_match( '/^(\d{4})-(\d)$/', $sem, $m ) ) {
		return ( $m[2] === '1' ? 'Apertura ' : 'Finalización ' ) . $m[1];
	}
	return $sem;
}

/** Calcula la tabla del torneo más reciente (semestre) desde eventsseason. */
function sf_compute_table() {
	$L = sf_league_id();
	$year = (int) wp_date( 'Y' );
	$events = array();
	foreach ( array( $year, $year - 1 ) as $y ) {
		$d = sf_api_get( '/eventsseason.php?id=' . $L . '&s=' . $y, sf_ttl() );
		if ( ! is_wp_error( $d ) && ! empty( $d['events'] ) ) {
			foreach ( $d['events'] as $ev ) { $events[ $ev['idEvent'] ?? wp_rand() ] = $ev; }
		}
	}
	// Partidos de liga finalizados, agrupados por semestre.
	$fin = array();
	foreach ( $events as $ev ) {
		if ( (int) ( $ev['idLeague'] ?? 0 ) !== $L || ! sf_ev_finished( $ev ) ) { continue; }
		$ts = sf_ev_ts( $ev );
		if ( ! $ts ) { continue; }
		$sem = wp_date( 'Y', $ts ) . '-' . ( (int) wp_date( 'n', $ts ) <= 6 ? '1' : '2' );
		$fin[] = array( 'ts' => $ts, 'sem' => $sem, 'ev' => $ev );
	}
	if ( empty( $fin ) ) { return array( 'rows' => array(), 'season' => '', 'final' => false, 'round' => 0 ); }

	// Semestre más reciente con partidos.
	$sems = array();
	foreach ( $fin as $m ) { $sems[ $m['sem'] ] = true; }
	$sem_keys = array_keys( $sems );
	usort( $sem_keys, fn( $x, $y ) => strcmp( $y, $x ) );
	$use = $sem_keys[0];

	$T = array();
	foreach ( $fin as $m ) {
		if ( $m['sem'] !== $use ) { continue; }
		$ev = $m['ev'];
		$hs = (int) $ev['intHomeScore']; $as = (int) $ev['intAwayScore'];
		sf_acc( $T, (int) ( $ev['idHomeTeam'] ?? 0 ), $ev['strHomeTeam'] ?? '', $ev['strHomeTeamBadge'] ?? '', $hs, $as );
		sf_acc( $T, (int) ( $ev['idAwayTeam'] ?? 0 ), $ev['strAwayTeam'] ?? '', $ev['strAwayTeamBadge'] ?? '', $as, $hs );
	}
	return array( 'rows' => sf_rank_rows( $T ), 'season' => $use, 'final' => ( $use !== sf_sem_now() ), 'round' => 0 );
}

/** Ordena los equipos acumulados (pts, dif. de gol, goles a favor) y numera las posiciones. */
function sf_rank_rows( $T ) {
	$rows = array_values( $T );
	usort( $rows, function( $x, $y ) {
		if ( $y['pts'] !== $x['pts'] ) { return $y['pts'] - $x['pts']; }
		$xd = $x['gf'] - $x['ga']; $yd = $y['gf'] - $y['ga'];
		if ( $yd !== $xd ) { return $yd - $xd; }
		return $y['gf'] - $x['gf'];
	} );

	$out = array(); $rank = 0;
	foreach ( $rows as $r ) {
		$rank++;
		$out[] = array( 'intRank' => $rank, 'idTeam' => $r['id'], 'strTeam' => $r['name'], 'strBadge' => $r['badge'], 'intPlayed' => $r['pj'], 'intPoints' => $r['pts'] );
	}
	return $out;
}

/* ============================================================
 * 3) HELPERS
 * ============================================================ */
function sf_is_sf_ev( $ev ) {
	$tid = sf_team_id();
	if ( $tid > 0 && ( (int) ( $ev['idHomeTeam'] ?? 0 ) === $tid || (int) ( $ev['idAwayTeam'] ?? 0 ) === $tid ) ) { return true; }
	return sf_is_sf_name( $ev['strHomeTeam'] ?? '' ) || sf_is_sf_name( $ev['strAwayTeam'] ?? '' );
}
function sf_ev_ts( $ev ) {
	if ( ! empty( $ev['strTimestamp'] ) ) { return strtotime( $ev['strTimestamp'] . ' UTC' ); }
	if ( ! empty( $ev['dateEvent'] ) ) { return strtotime( trim( $ev['dateEvent'] . ' ' . ( $ev['strTime'] ?? '00:00:00' ) ) . ' UTC' ); }
	return 0;
}
function sf_ev_finished( $ev ) {
	$hs = $ev['intHomeScore'] ?? null; $as = $ev['intAwayScore'] ?? null;
	return ( $hs !== null && $hs !== '' && $as !== null && $as !== '' );
}
/** Nombre corto en español para los equipos del diseño. */
function sf_name( $raw ) {
	$l = strtolower( trim( (string) $raw ) );
	$map = array(
		'santa fe'=>'Santa Fe','atletico nacional'=>'A. Nacional','atlético nacional'=>'A. Nacional',
		'independiente medellin'=>'Medellín','independiente medellín'=>'Medellín','deportes tolima'=>'Tolima',
		'millonarios'=>'Millonarios','junior'=>'Junior','once caldas'=>'Once Caldas','america de cali'=>'América',
		'américa de cali'=>'América','deportivo cali'=>'D. Cali','atletico bucaramanga'=>'Bucaramanga',
		'atlético bucaramanga'=>'Bucaramanga','aguilas doradas'=>'Á. Doradas','águilas doradas'=>'Á. Doradas',
		'rionegro'=>'Á. Doradas','deportivo pereira'=>'Pereira','deportivo pasto'=>'Pasto','la equidad'=>'La Equidad',
		'envigado'=>'Envigado','union magdalena'=>'U. Magdalena','unión magdalena'=>'U. Magdalena','alianza'=>'Alianza',
		'fortaleza'=>'Fortaleza','boyaca chico'=>'Boyacá Chicó','boyacá chicó'=>'Boyacá Chicó','llaneros'=>'Llaneros',
	);
	foreach ( $map as $k => $v ) { if ( strpos( $l, $k ) !== false ) { return $v; } }
	return $raw;
}
/** ¿El nombre corresponde al equipo activo? (según sus fragmentos 'match'). */
function sf_is_sf_name( $name ) {
	$l = strtolower( (string) $name );
	foreach ( sf_team()['match'] as $tok ) { if ( $tok !== '' && strpos( $l, $tok ) !== false ) { return true; } }
	return false;
}

function sf_badge_img( $url, $size = 28 ) {
	return $url
		? '<img class="sfh-logo" style="width:' . (int) $size . 'px;height:' . (int) $size . 'px" src="' . esc_url( $url ) . '" alt="" loading="lazy" onerror="this.style.display=\'none\'">'
		: '<span class="sfh-logo sfh-logo--ph" style="width:' . (int) $size . 'px;height:' . (int) $size . 'px"></span>';
}
/** ['Victoria'|'Empate'|'Derrota', clase, 'G'|'E'|'P'] desde la óptica de Santa Fe. */
function sf_result( $ev ) {
	if ( ! sf_ev_finished( $ev ) ) { return null; }
	$hs = (int) $ev['intHomeScore']; $as = (int) $ev['intAwayScore'];
	$tid = sf_team_id();
	$home_is_sf = ( $tid > 0 && (int) ( $ev['idHomeTeam'] ?? 0 ) === $tid ) || sf_is_sf_name( $ev['strHomeTeam'] ?? '' );
	$mine = $home_is_sf ? $hs : $as; $opp = $home_is_sf ? $as : $hs;
	if ( $mine > $opp ) { return array( 'Victoria', 'win', 'G' ); }
	if ( $mine < $opp ) { return array( 'Derrota', 'loss', 'P' ); }
	return array( 'Empate', 'draw', 'E' );
}
function sf_round_txt( $ev ) {
	$r = $ev['intRound'] ?? ''; $season = $ev['strSeason'] ?? '';
	$league = $ev['strLeague'] ?? '';
	$out = $league;
	if ( $r !== '' && $r !== '0' ) { $out .= ' · ' . __( 'Fecha', 'hub-santa-fe' ) . ' ' . $r; }
	return trim( $out, ' ·' );
}
function sf_icon( $name ) {
	$p = array(
		'tv'   => '<rect x="3" y="6" width="18" height="13" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M8 3l4 3 4-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
		'pin'  => '<path d="M12 21s7-6.4 7-11a7 7 0 1 0-14 0c0 4.6 7 11 7 11z" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="10" r="2.5" fill="currentColor"/>',
		'clock'=> '<circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 7v5l3 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
	);
	return '<svg class="sfh-i" viewBox="0 0 24 24" width="13" height="13" aria-hidden="true">' . ( $p[ $name ] ?? '' ) . '</svg>';
}
function sf_notice( $msg ) {
	$show = current_user_can( 'manage_options' ) ? esc_html( $msg ) : esc_html__( 'Datos no disponibles por ahora.', 'hub-santa-fe' );
	return sf_styles() . '<div class="sfh"><div class="sfh-state">' . $show . '</div></div>';
}

/* ============================================================
 * 4) ESTILOS
 * ============================================================ */
function sf_styles() {
	static $done = false;
	if ( $done ) { return ''; }
	$done = true;
	ob_start(); ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap">
<style id="sfh-css">
.sfh{--red:#D4111E;--red-bg:#FDEAEB;--red-2:var(--red);--ink:#13171F;--paper:#fff;--mist:#F1F2F4;--line:#E6E8EC;
--text:#14181F;--dim:#6B7280;--win:#16A34A;--draw:#E0A106;--loss:#DC2626;--gold:#FFD100;
color:var(--text);font-family:'Inter',system-ui,-apple-system,sans-serif;max-width:760px;margin:0 auto;line-height:1.45}
/* Temas de color por equipo (redefinen el acento --red/--red-bg).
   --red-2 es el color secundario de las franjas (por defecto = --red, o sea, plano). */
.sfh--blue{--red:#0B2C8A;--red-bg:#E9EDFB}   /* Millonarios */
.sfh--green{--red:#0B7A3B;--red-bg:#E7F4EC}  /* Atlético Nacional */
.sfh--green-dark{--red:#04502A;--red-bg:#E4F0E9}  /* Deportivo Cali (verde más oscuro) */
.sfh--red-dim{--red:#E1141C;--red-bg:#FDEBEC}  /* Independiente Medellín (rojo DIM) */
.sfh--red-blue{--red:#E1211F;--red-bg:#FDEAEA;--red-2:#123A80}  /* Junior de Barranquilla (rojo + azul) */
.sfh--scarlet{--red:#E32219;--red-bg:#FDEBE8}  /* América de Cali (rojo escarlata) */
.sfh *{box-sizing:border-box}
.sfh .sfh-i{vertical-align:-2px;flex:none}
.sfh-logo{object-fit:contain;flex:none}
.sfh-logo--ph{border-radius:50%;background:var(--line)}
.sfh-state{padding:24px;text-align:center;color:var(--dim);border:1px dashed var(--line);border-radius:12px}

/* PRÓXIMO */
.sfh-next{background:var(--paper);border:1px solid var(--line);border-radius:16px;overflow:hidden;box-shadow:0 1px 3px rgba(16,24,40,.06)}
.sfh-next-head{display:flex;justify-content:space-between;align-items:center;gap:10px;background:linear-gradient(100deg,var(--red) 0%,var(--red) 55%,var(--red-2) 100%);color:#fff;padding:9px 16px;font-size:.7rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase}
.sfh-next-head .cd b{color:var(--gold);font-size:.95rem;margin:0 1px}
.sfh-next-body{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:10px;padding:22px 16px 18px}
.sfh-nt{display:flex;flex-direction:column;align-items:center;gap:8px;text-align:center;min-width:0}
.sfh-nt .name{font-weight:800;font-size:1rem}
.sfh-nt .role{font-size:.62rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--dim)}
.sfh-vs{font-weight:900;color:var(--dim);font-size:.95rem;flex:none}
.sfh-meta4{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));border-top:1px solid var(--line)}
.sfh-meta4 .cell{padding:11px 12px;border-right:1px solid var(--line);text-align:center}
.sfh-meta4 .cell:last-child{border-right:0}
.sfh-meta4 .lab{display:block;font-size:.56rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--dim);margin-bottom:3px}
.sfh-meta4 .val{font-weight:700;font-size:.82rem;display:inline-flex;align-items:center;gap:5px}
.sfh-meta4 .val .sfh-i{color:#9AA4B2}
.sfh-cta{display:flex;gap:8px;padding:14px 16px;border-top:1px solid var(--line)}
.sfh-btn{flex:1;text-align:center;text-decoration:none;font-weight:800;font-size:.76rem;letter-spacing:.03em;text-transform:uppercase;padding:11px;border-radius:9px}
.sfh-btn--primary{background:linear-gradient(100deg,var(--red) 0%,var(--red) 55%,var(--red-2) 100%);color:#fff}
.sfh-btn--ghost{background:#fff;color:var(--text);border:1px solid var(--line)}

/* TABLA */
.sfh-table{width:100%;border-collapse:collapse;font-size:.88rem;border:1px solid var(--line);border-radius:12px;overflow:hidden}
.sfh-table th,.sfh-table td{padding:10px 8px;text-align:center;border-bottom:1px solid var(--line)}
.sfh-table th{font-size:.62rem;letter-spacing:.06em;text-transform:uppercase;color:var(--dim);font-weight:800;background:var(--mist)}
.sfh-table td.l,.sfh-table th.l{text-align:left;padding-left:14px}
.sfh-table tbody tr:last-child td{border-bottom:0}
.sfh-tm{display:flex;align-items:center;gap:9px;min-width:0}
.sfh-tm .t{font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sfh-rank{font-weight:800;color:var(--dim)}
.sfh-pts{font-weight:900}
.sfh-table tr.is-sf td{background:var(--red-bg)}
.sfh-table tr.is-sf .t{color:var(--red)}
.sfh-table tr.is-sf .sfh-rank{color:var(--red)}
.sfh-table tr.qual .sfh-rank{box-shadow:inset 3px 0 0 var(--red-2);padding-left:8px}
.sfh-cut td{padding:0;border:0}
.sfh-cut span{display:flex;align-items:center;gap:7px;background:var(--mist);color:var(--text);font-size:.6rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;padding:7px 14px;border-top:1px solid var(--line);border-bottom:1px solid var(--line)}
.sfh-cut span::before{content:"";width:9px;height:9px;border-radius:2px;background:var(--red);flex:none}
.sfh-cap{font-size:.7rem;color:var(--dim);margin:8px 2px 0;font-weight:600}
.sfh-demo{background:#FEF3C7;border:1px solid #FCD34D;color:#92400E;font-size:.72rem;font-weight:700;border-radius:8px;padding:7px 12px;margin-bottom:10px}

/* RESULTADOS */
.sfh-results{border:1px solid var(--line);border-radius:12px;overflow:hidden}
.sfh-row{display:grid;grid-template-columns:52px 1fr auto 1fr 84px;align-items:center;gap:8px;padding:11px 14px;border-bottom:1px solid var(--line);font-size:.88rem}
.sfh-row:last-of-type{border-bottom:0}
.sfh-row .d{font-size:.72rem;color:var(--dim);font-weight:600}
.sfh-row .hn{text-align:right;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sfh-row .an{text-align:left;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sfh-row .sc{color:var(--red);font-weight:900;white-space:nowrap;text-align:center}
.sfh-row .me{font-weight:800}
.sfh-res{justify-self:end;font-size:.56rem;font-weight:800;letter-spacing:.05em;text-transform:uppercase;padding:3px 7px;border-radius:5px;color:#fff;white-space:nowrap}
.sfh-res.win{background:var(--win)}.sfh-res.draw{background:var(--draw)}.sfh-res.loss{background:var(--loss)}
.sfh-form{display:flex;align-items:center;gap:8px;padding:12px 14px;font-size:.74rem;font-weight:700;color:var(--dim);text-transform:uppercase;letter-spacing:.04em}
.sfh-form .chips{display:flex;gap:5px}
.sfh-chip{width:20px;height:20px;border-radius:5px;color:#fff;font-size:.64rem;font-weight:900;display:flex;align-items:center;justify-content:center}
.sfh-chip.win{background:var(--win)}.sfh-chip.draw{background:var(--draw)}.sfh-chip.loss{background:var(--loss)}

@media(max-width:480px){
.sfh-next-body{padding:16px 10px}.sfh-nt .name{font-size:.9rem}
.sfh-row{grid-template-columns:44px 1fr auto 1fr 70px;font-size:.8rem}
.sfh-res{font-size:.5rem;padding:3px 5px}
}
</style>
	<?php
	return ob_get_clean();
}

/* ============================================================
 * 5) MODO DEMO (datos de ejemplo)
 * ============================================================ */
function sf_demo() { return (bool) get_option( 'sf_demo', 0 ); }

/** Aviso visible solo para administradores cuando el modo demo está activo. */
function sf_demo_flag() {
	if ( sf_demo() && current_user_can( 'manage_options' ) ) {
		return '<div class="sfh"><div class="sfh-demo">' . esc_html__( '● Datos de demostración activos (solo tú ves este aviso). Desactívalo en Ajustes → Hub Santa Fe.', 'hub-santa-fe' ) . '</div></div>';
	}
	return '';
}
function sf_dummy_next() {
	$me    = sf_team()['label'];
	$rival = sf_is_default_team() ? 'Millonarios' : 'Independiente Santa Fe';
	return array(
		'idHomeTeam' => sf_team_id(), 'strHomeTeam' => $me, 'strHomeTeamBadge' => '',
		'idAwayTeam' => 0, 'strAwayTeam' => $rival, 'strAwayTeamBadge' => '',
		'strTimestamp' => gmdate( 'Y-m-d\TH:i:s', time() + 9 * DAY_IN_SECONDS + 6 * HOUR_IN_SECONDS + 12 * MINUTE_IN_SECONDS ),
		'intRound' => '5', 'strLeague' => 'Liga BetPlay', 'strSeason' => (string) wp_date( 'Y' ),
		'intHomeScore' => null, 'intAwayScore' => null,
	);
}
function sf_dummy_table() {
	// Nombres completos para que el resaltado por nombre funcione con cualquier equipo activo.
	$teams = array(
		array( 'Atlético Nacional', 38 ), array( 'Millonarios', 35 ), array( 'Atlético Junior', 33 ),
		array( 'Tolima', 31 ), array( 'Independiente Santa Fe', 29 ), array( 'Once Caldas', 27 ),
		array( 'Independiente Medellín', 26 ), array( 'Bucaramanga', 25 ), array( 'América', 23 ), array( 'Deportivo Cali', 22 ),
	);
	$rows = array(); $rank = 0;
	foreach ( $teams as $t ) {
		$rank++;
		$rows[] = array(
			'intRank' => $rank, 'idTeam' => ( sf_is_sf_name( $t[0] ) ? sf_team_id() : 0 ),
			'strTeam' => $t[0], 'strBadge' => '', 'intPlayed' => 18, 'intPoints' => $t[1],
		);
	}
	return array( 'rows' => $rows, 'season' => '', 'final' => false );
}
function sf_dummy_results() {
	$T  = sf_team_id();
	$me = sf_team()['label'];
	$mk = function( $h, $h_sf, $a, $a_sf, $hs, $as, $days ) use ( $T ) {
		return array(
			'idEvent' => 'demo' . $days,
			'idHomeTeam' => $h_sf ? $T : 0, 'strHomeTeam' => $h,
			'idAwayTeam' => $a_sf ? $T : 0, 'strAwayTeam' => $a,
			'intHomeScore' => (string) $hs, 'intAwayScore' => (string) $as,
			'strTimestamp' => gmdate( 'Y-m-d\TH:i:s', time() - $days * DAY_IN_SECONDS ),
		);
	};
	return array(
		$mk( $me, true, 'Atlético Nacional', false, 2, 0, 2 ),
		$mk( 'D. Tolima', false, $me, true, 1, 1, 9 ),
		$mk( $me, true, 'Once Caldas', false, 3, 1, 16 ),
		$mk( 'Junior', false, $me, true, 2, 1, 23 ),
		$mk( $me, true, 'La Equidad', false, 1, 0, 30 ),
	);
}

/* ============================================================
 * 6) SHORTCODES
 * ============================================================ */

/** [santafe_proximo previa="URL" ver="URL"] */
function sf_sc_proximo( $atts ) {
	$a = shortcode_atts( array( 'previa' => '', 'ver' => '', 'equipo' => 'santafe' ), $atts, 'santafe_proximo' );
	sf_set_team( $a['equipo'] );

	$now = time(); $next = null;
	if ( sf_demo() ) {
		$next = sf_dummy_next();
	} else {
		$cands = array();
		foreach ( sf_leagues() as $lid ) {
			foreach ( sf_league_events( $lid, 'next' ) as $ev ) { $cands[] = $ev; }
		}
		// Refuerzo por fechas: la liga recorta eventsnextleague a un solo partido.
		foreach ( sf_team_round_events( 0, 4 ) as $ev ) { $cands[] = $ev; }
		foreach ( $cands as $ev ) {
			if ( ! sf_is_sf_ev( $ev ) || sf_ev_finished( $ev ) ) { continue; }
			$ts = sf_ev_ts( $ev );
			if ( $ts && $ts >= $now - 2 * HOUR_IN_SECONDS ) {
				if ( $next === null || $ts < sf_ev_ts( $next ) ) { $next = $ev; }
			}
		}
	}
	if ( ! $next ) {
		return sf_styles() . '<div class="' . esc_attr( sf_theme_class() ) . '"><div class="sfh-state">' . esc_html__( 'No hay próximo partido programado por ahora.', 'hub-santa-fe' ) . '</div></div>';
	}

	$ts = sf_ev_ts( $next );
	$tid = sf_team_id();
	$home_is_sf = ( $tid > 0 && (int) ( $next['idHomeTeam'] ?? 0 ) === $tid ) || sf_is_sf_name( $next['strHomeTeam'] ?? '' );
	$hname = sf_name( $next['strHomeTeam'] ?? '' ); $aname = sf_name( $next['strAwayTeam'] ?? '' );
	$hbadge = $next['strHomeTeamBadge'] ?? ''; $abadge = $next['strAwayTeamBadge'] ?? '';

	$cells  = '<div class="cell"><span class="lab">' . esc_html__( 'Fecha', 'hub-santa-fe' ) . '</span><span class="val">' . esc_html( wp_date( 'D j M', $ts ) ) . '</span></div>';
	$cells .= '<div class="cell"><span class="lab">' . esc_html__( 'Hora', 'hub-santa-fe' ) . '</span><span class="val">' . sf_icon( 'clock' ) . esc_html( wp_date( 'g:i a', $ts ) ) . '</span></div>';
	if ( $home_is_sf && get_option( 'sf_estadio', '' ) ) {
		$cells .= '<div class="cell"><span class="lab">' . esc_html__( 'Estadio', 'hub-santa-fe' ) . '</span><span class="val">' . sf_icon( 'pin' ) . esc_html( get_option( 'sf_estadio' ) ) . '</span></div>';
	}
	if ( get_option( 'sf_tv', '' ) ) {
		$cells .= '<div class="cell"><span class="lab">' . esc_html__( 'Cómo ver', 'hub-santa-fe' ) . '</span><span class="val">' . sf_icon( 'tv' ) . esc_html( get_option( 'sf_tv' ) ) . '</span></div>';
	}

	$cta = '';
	if ( $a['previa'] || $a['ver'] ) {
		$cta = '<div class="sfh-cta">';
		if ( $a['previa'] ) { $cta .= '<a class="sfh-btn sfh-btn--primary" href="' . esc_url( $a['previa'] ) . '">' . esc_html__( 'Previa del partido', 'hub-santa-fe' ) . '</a>'; }
		if ( $a['ver'] )    { $cta .= '<a class="sfh-btn sfh-btn--ghost" href="' . esc_url( $a['ver'] ) . '">' . esc_html__( 'Cómo ver', 'hub-santa-fe' ) . '</a>'; }
		$cta .= '</div>';
	}

	$uid = 'sfc' . wp_rand( 1000, 9999 );
	ob_start(); ?>
	<div class="<?php echo esc_attr( sf_theme_class() ); ?>"><div class="sfh-next">
		<div class="sfh-next-head">
			<span class="comp"><?php echo esc_html( sf_round_txt( $next ) ); ?></span>
			<span class="cd" id="<?php echo esc_attr( $uid ); ?>" data-ts="<?php echo esc_attr( $ts ); ?>"><?php esc_html_e( 'Faltan', 'hub-santa-fe' ); ?> <span data-out>—</span></span>
		</div>
		<div class="sfh-next-body">
			<div class="sfh-nt"><?php echo sf_badge_img( $hbadge, 46 ); // phpcs:ignore ?><span class="name"><?php echo esc_html( $hname ); ?></span><span class="role"><?php esc_html_e( 'Local', 'hub-santa-fe' ); ?></span></div>
			<div class="sfh-vs">VS</div>
			<div class="sfh-nt"><?php echo sf_badge_img( $abadge, 46 ); // phpcs:ignore ?><span class="name"><?php echo esc_html( $aname ); ?></span><span class="role"><?php esc_html_e( 'Visitante', 'hub-santa-fe' ); ?></span></div>
		</div>
		<div class="sfh-meta4"><?php echo $cells; // phpcs:ignore ?></div>
		<?php echo $cta; // phpcs:ignore ?>
	</div></div>
	<script>(function(){var el=document.getElementById("<?php echo esc_js( $uid ); ?>");if(!el)return;var dl=parseInt(el.dataset.ts,10)*1000;function t(){var d=dl-Date.now();var o=el.querySelector("[data-out]");if(d<=0){o.textContent="¡Hoy!";return}var dd=Math.floor(d/864e5),hh=Math.floor(d/36e5)%24,mm=Math.floor(d/6e4)%60;o.innerHTML="<b>"+dd+"</b>D <b>"+hh+"</b>H <b>"+mm+"</b>M"}t();setInterval(t,60000)})();</script>
	<?php
	return sf_styles() . sf_demo_flag() . ob_get_clean();
}
add_shortcode( 'santafe_proximo', 'sf_sc_proximo' );

/** [santafe_tabla limite="0" corte="8"] */
function sf_sc_tabla( $atts ) {
	$a = shortcode_atts( array( 'limite' => 0, 'corte' => 8, 'equipo' => 'santafe' ), $atts, 'santafe_tabla' );
	sf_set_team( $a['equipo'] );
	$t = sf_demo() ? sf_dummy_table() : sf_get_table();
	$rows = $t['rows'];
	if ( empty( $rows ) ) {
		return sf_styles() . '<div class="' . esc_attr( sf_theme_class() ) . '"><div class="sfh-state">' . esc_html__( 'No hay partidos suficientes para construir la tabla todavía.', 'hub-santa-fe' ) . '</div></div>';
	}
	$corte = (int) $a['corte']; $limite = (int) $a['limite']; $tid = sf_team_id();

	$out = sf_styles() . '<div class="' . esc_attr( sf_theme_class() ) . '"><table class="sfh-table"><thead><tr><th class="l">#</th><th class="l">' . esc_html__( 'Equipo', 'hub-santa-fe' ) . '</th><th>PJ</th><th class="sfh-pts">PTS</th></tr></thead><tbody>';
	$n = 0;
	foreach ( $rows as $r ) {
		$n++;
		if ( $limite > 0 && $n > $limite ) { break; }
		$rank = (int) ( $r['intRank'] ?? $n );
		$sf = ( $tid > 0 && (int) ( $r['idTeam'] ?? 0 ) === $tid ) || sf_is_sf_name( $r['strTeam'] ?? '' );
		$out .= '<tr class="' . ( $sf ? 'is-sf ' : '' ) . ( $rank <= $corte ? 'qual' : '' ) . '">'
			. '<td><span class="sfh-rank">' . esc_html( $rank ) . '</span></td>'
			. '<td class="l"><span class="sfh-tm">' . sf_badge_img( $r['strBadge'] ?? '', 22 ) . '<span class="t">' . esc_html( sf_name( $r['strTeam'] ?? '' ) ) . '</span></span></td>'
			. '<td>' . (int) ( $r['intPlayed'] ?? 0 ) . '</td>'
			. '<td class="sfh-pts">' . (int) ( $r['intPoints'] ?? 0 ) . '</td></tr>';
		if ( $rank === $corte && ( $limite === 0 || $corte < $limite ) ) {
			$out .= '<tr class="sfh-cut"><td colspan="4"><span>' . esc_html__( 'Clasifican a cuadrangulares', 'hub-santa-fe' ) . '</span></td></tr>';
		}
	}
	$out .= '</tbody></table>';
	if ( ! empty( $t['season'] ) ) {
		if ( ! empty( $t['final'] ) ) {
			$cap = sprintf( esc_html__( 'Tabla final · %s', 'hub-santa-fe' ), esc_html( sf_sem_label( $t['season'] ) ) );
		} elseif ( ! empty( $t['round'] ) ) {
			$cap = sprintf( esc_html__( '%1$s · Fecha %2$d', 'hub-santa-fe' ), esc_html( sf_sem_label( $t['season'] ) ), (int) $t['round'] );
		} else {
			$cap = esc_html( sf_sem_label( $t['season'] ) );
		}
		$out .= '<p class="sfh-cap">' . $cap . '</p>';
	}
	return sf_demo_flag() . $out . '</div>';
}
add_shortcode( 'santafe_tabla', 'sf_sc_tabla' );

/** [santafe_resultados limite="5"] */
function sf_sc_resultados( $atts ) {
	$a = shortcode_atts( array( 'limite' => 5, 'equipo' => 'santafe' ), $atts, 'santafe_resultados' );
	sf_set_team( $a['equipo'] );

	if ( sf_demo() ) {
		$last = array_slice( sf_dummy_results(), 0, max( 1, (int) $a['limite'] ) );
	} else {
		$evs = array();
		foreach ( sf_leagues() as $lid ) {
			foreach ( sf_league_events( $lid, 'past' ) as $ev ) {
				if ( sf_is_sf_ev( $ev ) && sf_ev_finished( $ev ) ) { $evs[ $ev['idEvent'] ?? ( $ev['strEvent'] ?? wp_rand() ) ] = $ev; }
			}
		}
		// Refuerzo por fechas: la liga recorta eventspastleague a un solo partido.
		foreach ( sf_team_round_events( 6, 0 ) as $id => $ev ) {
			if ( sf_ev_finished( $ev ) ) { $evs[ $id ] = $ev; }
		}
		$evs = array_values( $evs );
		usort( $evs, fn( $x, $y ) => sf_ev_ts( $y ) <=> sf_ev_ts( $x ) );
		$last = array_slice( $evs, 0, max( 1, (int) $a['limite'] ) );
	}
	if ( empty( $last ) ) {
		return sf_styles() . '<div class="' . esc_attr( sf_theme_class() ) . '"><div class="sfh-state">' . esc_html__( 'Aún no hay partidos recientes.', 'hub-santa-fe' ) . '</div></div>';
	}

	$rows = ''; $chips = '';
	foreach ( $last as $ev ) {
		$res = sf_result( $ev );
		$pill = $res ? '<span class="sfh-res ' . esc_attr( $res[1] ) . '">' . esc_html( $res[0] ) . '</span>' : '<span></span>';
		$h_me = sf_is_sf_name( $ev['strHomeTeam'] ?? '' ) ? ' me' : ''; $a_me = sf_is_sf_name( $ev['strAwayTeam'] ?? '' ) ? ' me' : '';
		$rows .= '<div class="sfh-row">'
			. '<span class="d">' . esc_html( wp_date( 'j M', sf_ev_ts( $ev ) ) ) . '</span>'
			. '<span class="hn' . $h_me . '">' . esc_html( sf_name( $ev['strHomeTeam'] ?? '' ) ) . '</span>'
			. '<span class="sc">' . (int) $ev['intHomeScore'] . '-' . (int) $ev['intAwayScore'] . '</span>'
			. '<span class="an' . $a_me . '">' . esc_html( sf_name( $ev['strAwayTeam'] ?? '' ) ) . '</span>'
			. $pill . '</div>';
		if ( $res ) { $chips .= '<span class="sfh-chip ' . esc_attr( $res[1] ) . '">' . esc_html( $res[2] ) . '</span>'; }
	}

	return sf_styles() . sf_demo_flag() . '<div class="' . esc_attr( sf_theme_class() ) . '"><div class="sfh-results">' . $rows . '</div>'
		. ( $chips ? '<div class="sfh-form">' . esc_html__( 'Forma reciente', 'hub-santa-fe' ) . ' <span class="chips">' . $chips . '</span></div>' : '' )
		. '</div>';
}
add_shortcode( 'santafe_resultados', 'sf_sc_resultados' );

/* ============================================================
 * 6) AJUSTES
 * ============================================================ */
add_action( 'admin_menu', function() {
	add_options_page( __( 'Hub Santa Fe', 'hub-santa-fe' ), __( 'Hub Santa Fe', 'hub-santa-fe' ), 'manage_options', 'hub-santa-fe', 'sf_settings_page' );
} );
add_action( 'admin_init', function() {
	foreach ( array(
		'sf_key' => 'sanitize_text_field', 'sf_team' => 'absint', 'sf_league' => 'absint',
		'sf_leagues_extra' => 'sanitize_text_field', 'sf_cache_hours' => 'absint',
		'sf_tv' => 'sanitize_text_field', 'sf_estadio' => 'sanitize_text_field', 'sf_demo' => 'absint',
		// Copa (fase final): liga, temporada y datos editoriales.
		'sf_cup_league' => 'absint', 'sf_cup_season' => 'sanitize_text_field', 'sf_cup_live_secs' => 'absint',
		'sf_cup_minuto_url' => 'esc_url_raw', 'sf_cup_nota' => 'sanitize_text_field',
		'sf_cup_grupos' => 'sanitize_textarea_field', 'sf_cup_goleadores' => 'sanitize_textarea_field',
		'sf_cup_palmares' => 'sanitize_textarea_field',
	) as $opt => $cb ) {
		register_setting( 'sf_settings', $opt, array( 'sanitize_callback' => $cb ) );
	}
} );

function sf_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	if ( isset( $_POST['sf_flush'] ) && check_admin_referer( 'sf_flush' ) ) {
		sf_flush_cache();
		echo '<div class="updated notice"><p>' . esc_html__( 'Caché limpiada.', 'hub-santa-fe' ) . '</p></div>';
	}
	$search_html = '';
	if ( isset( $_POST['sf_search'] ) && check_admin_referer( 'sf_search' ) ) {
		$q = sanitize_text_field( wp_unslash( $_POST['sf_q'] ?? '' ) );
		if ( $q ) {
			$r = sf_api_get( '/searchteams.php?t=' . rawurlencode( $q ), 0, false );
			if ( is_wp_error( $r ) ) {
				$search_html = '<p style="color:#b32d2e">' . esc_html( $r->get_error_message() ) . '</p>';
			} else {
				$rows = '';
				foreach ( $r['teams'] ?? array() as $t ) {
					$rows .= '<tr><td><img src="' . esc_url( $t['strBadge'] ?? '' ) . '" width="24" height="24" style="vertical-align:middle"></td><td><code>' . (int) ( $t['idTeam'] ?? 0 ) . '</code></td><td>' . esc_html( $t['strTeam'] ?? '' ) . '</td><td>' . esc_html( $t['strLeague'] ?? '' ) . '</td></tr>';
				}
				$search_html = $rows ? '<table class="widefat striped" style="max-width:620px;margin-top:8px"><thead><tr><th></th><th>ID</th><th>Equipo</th><th>Liga</th></tr></thead><tbody>' . $rows . '</tbody></table>' : '<p>' . esc_html__( 'Sin resultados.', 'hub-santa-fe' ) . '</p>';
			}
		}
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Hub Santa Fe — Widgets', 'hub-santa-fe' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'sf_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Modo demostración', 'hub-santa-fe' ); ?></th>
				<td><label><input name="sf_demo" type="checkbox" value="1" <?php checked( 1, (int) get_option( 'sf_demo', 0 ) ); ?>> <?php esc_html_e( 'Mostrar datos de ejemplo en los shortcodes (para previsualizar el diseño sin la API).', 'hub-santa-fe' ); ?></label>
				<p class="description"><?php esc_html_e( 'Útil para ver cómo se ven los widgets. Recuerda desactivarlo en producción; mientras esté activo verás un aviso amarillo (solo administradores).', 'hub-santa-fe' ); ?></p></td></tr>
				<tr><th scope="row"><label for="sf_key"><?php esc_html_e( 'API key (TheSportsDB)', 'hub-santa-fe' ); ?></label></th>
				<td><input name="sf_key" id="sf_key" type="text" class="regular-text" value="<?php echo esc_attr( get_option( 'sf_key', '123' ) ); ?>" autocomplete="off">
				<p class="description"><?php printf( esc_html__( '«123» es la clave de prueba pública (compartida y limitada). Para más estabilidad, consigue una propia en %s.', 'hub-santa-fe' ), '<a href="https://www.thesportsdb.com/" target="_blank" rel="noopener">thesportsdb.com</a>' ); ?></p></td></tr>
				<tr><th scope="row"><label for="sf_team"><?php esc_html_e( 'ID del equipo', 'hub-santa-fe' ); ?></label></th>
				<td><input name="sf_team" id="sf_team" type="number" value="<?php echo esc_attr( get_option( 'sf_team', 137621 ) ); ?>" class="regular-text">
				<p class="description"><?php esc_html_e( '137621 = Independiente Santa Fe. Verifícalo con el buscador de abajo.', 'hub-santa-fe' ); ?></p></td></tr>
				<tr><th scope="row"><label for="sf_league"><?php esc_html_e( 'ID de la liga', 'hub-santa-fe' ); ?></label></th>
				<td><input name="sf_league" id="sf_league" type="number" value="<?php echo esc_attr( get_option( 'sf_league', 4497 ) ); ?>" class="regular-text">
				<p class="description"><?php esc_html_e( '4497 = Colombia Categoría Primera A (Liga BetPlay). Se usa para la tabla y los partidos.', 'hub-santa-fe' ); ?></p></td></tr>
				<tr><th scope="row"><label for="sf_leagues_extra"><?php esc_html_e( 'Ligas extra (internacionales)', 'hub-santa-fe' ); ?></label></th>
				<td><input name="sf_leagues_extra" id="sf_leagues_extra" type="text" class="regular-text" value="<?php echo esc_attr( get_option( 'sf_leagues_extra', '' ) ); ?>" placeholder="ej. 4480, 4481">
				<p class="description"><?php esc_html_e( 'IDs separados por coma para incluir Libertadores/Sudamericana en próximo y resultados. Búscalos por nombre en thesportsdb.com.', 'hub-santa-fe' ); ?></p></td></tr>
				<tr><th scope="row"><label for="sf_cache_hours"><?php esc_html_e( 'Caché (horas)', 'hub-santa-fe' ); ?></label></th>
				<td><input name="sf_cache_hours" id="sf_cache_hours" type="number" min="1" max="48" value="<?php echo esc_attr( get_option( 'sf_cache_hours', 3 ) ); ?>" class="small-text"></td></tr>
				<tr><th scope="row"><label for="sf_tv"><?php esc_html_e( 'Canal de TV', 'hub-santa-fe' ); ?></label></th>
				<td><input name="sf_tv" id="sf_tv" type="text" class="regular-text" value="<?php echo esc_attr( get_option( 'sf_tv', 'Win Sports+' ) ); ?>">
				<p class="description"><?php esc_html_e( 'Editorial: se muestra en «Cómo ver» del próximo partido. Vacío = oculto.', 'hub-santa-fe' ); ?></p></td></tr>
				<tr><th scope="row"><label for="sf_estadio"><?php esc_html_e( 'Estadio local', 'hub-santa-fe' ); ?></label></th>
				<td><input name="sf_estadio" id="sf_estadio" type="text" class="regular-text" value="<?php echo esc_attr( get_option( 'sf_estadio', 'El Campín' ) ); ?>">
				<p class="description"><?php esc_html_e( 'Editorial: solo cuando Santa Fe juega de local.', 'hub-santa-fe' ); ?></p></td></tr>
			</table>

			<h2><?php esc_html_e( 'Copa (fase final)', 'hub-santa-fe' ); ?></h2>
			<p class="description" style="max-width:760px"><?php esc_html_e( 'Alimenta los shortcodes [copa_…]: llave de eliminación, resultados por fase, próximos partidos, fase de grupos, goleadores y palmarés.', 'hub-santa-fe' ); ?></p>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="sf_cup_league"><?php esc_html_e( 'ID de la copa', 'hub-santa-fe' ); ?></label></th>
				<td><input name="sf_cup_league" id="sf_cup_league" type="number" value="<?php echo esc_attr( get_option( 'sf_cup_league', 5183 ) ); ?>" class="regular-text">
				<p class="description"><?php esc_html_e( '5183 = Copa Colombia (Copa BetPlay). Sirve cualquier torneo de copa de TheSportsDB; búscalo con el buscador de abajo.', 'hub-santa-fe' ); ?></p></td></tr>
				<tr><th scope="row"><label for="sf_cup_season"><?php esc_html_e( 'Temporada de la copa', 'hub-santa-fe' ); ?></label></th>
				<td><input name="sf_cup_season" id="sf_cup_season" type="text" class="regular-text" value="<?php echo esc_attr( get_option( 'sf_cup_season', '' ) ); ?>" placeholder="<?php echo esc_attr( wp_date( 'Y' ) ); ?>">
				<p class="description"><?php esc_html_e( 'Vacío = año actual. Se puede sobrescribir por shortcode con temporada="2025".', 'hub-santa-fe' ); ?></p></td></tr>
				<tr><th scope="row"><label for="sf_cup_live_secs"><?php esc_html_e( 'Refresco en vivo (segundos)', 'hub-santa-fe' ); ?></label></th>
				<td><input name="sf_cup_live_secs" id="sf_cup_live_secs" type="number" min="30" max="3600" value="<?php echo esc_attr( get_option( 'sf_cup_live_secs', 120 ) ); ?>" class="small-text">
				<p class="description"><?php esc_html_e( 'Cada cuánto se vuelven a pedir los partidos de hoy para el marcador en vivo. El resto del torneo usa la caché normal.', 'hub-santa-fe' ); ?></p></td></tr>
				<tr><th scope="row"><label for="sf_cup_minuto_url"><?php esc_html_e( 'Enlace «Minuto a minuto»', 'hub-santa-fe' ); ?></label></th>
				<td><input name="sf_cup_minuto_url" id="sf_cup_minuto_url" type="url" class="regular-text" value="<?php echo esc_attr( get_option( 'sf_cup_minuto_url', '' ) ); ?>" placeholder="https://…">
				<p class="description"><?php esc_html_e( 'Se muestra en el partido destacado. Vacío = sin enlace. También por shortcode: [copa_partido enlace="…"].', 'hub-santa-fe' ); ?></p></td></tr>
				<tr><th scope="row"><label for="sf_cup_nota"><?php esc_html_e( 'Nota bajo la llave', 'hub-santa-fe' ); ?></label></th>
				<td><input name="sf_cup_nota" id="sf_cup_nota" type="text" class="large-text" value="<?php echo esc_attr( get_option( 'sf_cup_nota', '' ) ); ?>" placeholder="El campeón clasifica a la Copa Libertadores y disputa la Superliga.">
				</td></tr>
				<tr><th scope="row"><label for="sf_cup_grupos"><?php esc_html_e( 'Grupos de la copa', 'hub-santa-fe' ); ?></label></th>
				<td><textarea name="sf_cup_grupos" id="sf_cup_grupos" rows="4" class="large-text code" placeholder="A: Atlético Nacional, Deportivo Cali, Deportivo Pasto, Llaneros"><?php echo esc_textarea( get_option( 'sf_cup_grupos', '' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Una línea por grupo: «A: Equipo 1, Equipo 2, …». Solo hace falta si la API no marca el grupo de cada partido; si lo marca, este campo se ignora.', 'hub-santa-fe' ); ?></p></td></tr>
				<tr><th scope="row"><label for="sf_cup_goleadores"><?php esc_html_e( 'Goleadores de la copa', 'hub-santa-fe' ); ?></label></th>
				<td><textarea name="sf_cup_goleadores" id="sf_cup_goleadores" rows="6" class="large-text code" placeholder="Alfredo Morelos | Atlético Nacional | 7 | 2 | 6"><?php echo esc_textarea( get_option( 'sf_cup_goleadores', '' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Una línea por jugador: «Jugador | Equipo | PJ | Asistencias | Goles». Solo se usa cuando la API no publica los goles del torneo (TheSportsDB no los trae para el fútbol colombiano).', 'hub-santa-fe' ); ?></p></td></tr>
				<tr><th scope="row"><label for="sf_cup_palmares"><?php esc_html_e( 'Palmarés de la copa', 'hub-santa-fe' ); ?></label></th>
				<td><textarea name="sf_cup_palmares" id="sf_cup_palmares" rows="8" class="large-text code" placeholder="2025 | Independiente Medellín | Atlético Nacional | 2–1 g."><?php echo esc_textarea( get_option( 'sf_cup_palmares', '' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Una línea por final: «Año | Campeón | Subcampeón | Marcador». El campeón de la temporada en curso se agrega solo en cuanto la final queda definida.', 'hub-santa-fe' ); ?></p></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<form method="post"><?php wp_nonce_field( 'sf_flush' ); ?><input type="hidden" name="sf_flush" value="1"><?php submit_button( __( 'Limpiar caché ahora', 'hub-santa-fe' ), 'secondary' ); ?></form>
		<hr>
		<h2><?php esc_html_e( 'Buscar ID de equipo', 'hub-santa-fe' ); ?></h2>
		<form method="post"><?php wp_nonce_field( 'sf_search' ); ?>
			<input type="text" name="sf_q" placeholder="Independiente Santa Fe" class="regular-text" value="<?php echo isset( $_POST['sf_q'] ) ? esc_attr( wp_unslash( $_POST['sf_q'] ) ) : ''; ?>">
			<input type="hidden" name="sf_search" value="1">
			<?php submit_button( __( 'Buscar', 'hub-santa-fe' ), 'secondary', '', false ); ?>
		</form>
		<?php echo $search_html; // phpcs:ignore ?>
		<hr>
		<h2><?php esc_html_e( 'Shortcodes', 'hub-santa-fe' ); ?></h2>
		<table class="widefat striped" style="max-width:760px"><tbody>
			<tr><td><code>[santafe_proximo]</code></td><td><?php esc_html_e( 'Próximo partido + contador. Attrs: equipo, previa="URL", ver="URL".', 'hub-santa-fe' ); ?></td></tr>
			<tr><td><code>[santafe_tabla]</code></td><td><?php esc_html_e( 'Tabla Liga BetPlay. Attrs: equipo, limite, corte (def. 8).', 'hub-santa-fe' ); ?></td></tr>
			<tr><td><code>[santafe_resultados limite="5"]</code></td><td><?php esc_html_e( 'Últimos partidos + forma. Attrs: equipo, limite.', 'hub-santa-fe' ); ?></td></tr>
			<tr><td colspan="2"><strong><?php esc_html_e( 'Copa (fase final)', 'hub-santa-fe' ); ?></strong> — <?php esc_html_e( 'todos aceptan: liga, temporada, titulo (o titulo="no"), equipo (color), ancho="estrecho" y demo="si".', 'hub-santa-fe' ); ?></td></tr>
			<tr><td><code>[copa_partido]</code></td><td><?php esc_html_e( 'Partido destacado: en vivo con minuto, o el próximo, o el último. Attrs: enlace="URL", logos="si".', 'hub-santa-fe' ); ?></td></tr>
			<tr><td><code>[copa_llave]</code></td><td><?php esc_html_e( 'Llave de eliminación con globales y clasificados. Attrs: desde="cuartos|octavos|semifinales", nota="…".', 'hub-santa-fe' ); ?></td></tr>
			<tr><td><code>[copa_resultados]</code></td><td><?php esc_html_e( 'Resultados con pestañas por fase (Cuartos · Ida, Cuartos · Vuelta…). Attrs: fases="3", limite="10".', 'hub-santa-fe' ); ?></td></tr>
			<tr><td><code>[copa_proximos]</code></td><td><?php esc_html_e( 'Próximos partidos con fecha, hora, fase, estadio y TV. Attrs: limite="4", tv="Win Sports+".', 'hub-santa-fe' ); ?></td></tr>
			<tr><td><code>[copa_goleadores]</code></td><td><?php esc_html_e( 'Tabla de goleadores (API si la publica; si no, la lista de los ajustes). Attrs: limite="6".', 'hub-santa-fe' ); ?></td></tr>
			<tr><td><code>[copa_grupos]</code></td><td><?php esc_html_e( 'Fase de grupos con pestañas, PJ/G/E/P/GF/GC/DG/PTS y últimos 5. Attrs: clasifican="2", grupos="A,B,C,D".', 'hub-santa-fe' ); ?></td></tr>
			<tr><td><code>[copa_palmares]</code></td><td><?php esc_html_e( 'Más títulos + finales por año. Attrs: limite="6", titulos="5".', 'hub-santa-fe' ); ?></td></tr>
			<tr><td><code>[copa_fases]</code></td><td><?php esc_html_e( 'Chips de navegación por fase (enlazan a #copa-grupos, #copa-cuartos, #copa-semis…). Attrs: activa="semifinales".', 'hub-santa-fe' ); ?></td></tr>
		</tbody></table>
		<p class="description"><?php esc_html_e( 'Parámetro equipo: "santafe" (rojo, por defecto), "millonarios" (azul), "nacional" (verde), "cali" (verde oscuro), "medellin" (rojo DIM), "junior" (rojo y azul) o "america" (rojo escarlata). Ejemplo: [santafe_tabla equipo="america"].', 'hub-santa-fe' ); ?></p>
			<p class="description"><?php esc_html_e( 'Nota: TheSportsDB no tiene fichajes; esa sección es editorial. Los títulos de sección los pones con tu constructor.', 'hub-santa-fe' ); ?></p>
	</div>
	<?php
}

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=hub-santa-fe' ) ) . '">' . esc_html__( 'Ajustes', 'hub-santa-fe' ) . '</a>' );
	return $links;
} );

/* ============================================================
 * 7) COPA — MOTOR DE DATOS
 * ------------------------------------------------------------
 * Fase final de un torneo de copa (por defecto Copa Colombia /
 * Copa BetPlay, liga 5183 en TheSportsDB): llaves de eliminación,
 * resultados por fase, próximos partidos, fase de grupos,
 * goleadores y palmarés.
 *
 * Todo se arma desde eventsround.php, que con la clave gratuita no
 * viene recortado (eventsseason.php sí: devuelve solo 15 partidos).
 * Rondas de TheSportsDB: 1..8 = fases de grupos/fechas,
 * 32 = dieciseisavos, 16 = octavos, 125 = cuartos, 150 = semifinales,
 * 200 = final.
 * ============================================================ */

/** Liga del torneo de copa (atributo liga="…" > ajuste > 5183). */
function sf_cup_league() {
	$l = (int) ( $GLOBALS['sf_cup_league'] ?? 0 );
	if ( $l > 0 ) { return $l; }
	$o = (int) get_option( 'sf_cup_league', 5183 );
	return $o > 0 ? $o : 5183;
}
/** Temporada (atributo temporada="…" > ajuste > año actual). */
function sf_cup_season() {
	$s = trim( (string) ( $GLOBALS['sf_cup_season'] ?? '' ) );
	if ( $s === '' ) { $s = trim( (string) get_option( 'sf_cup_season', '' ) ); }
	return $s !== '' ? $s : (string) wp_date( 'Y' );
}
/** Caché corta de los partidos de hoy (marcador en vivo). */
function sf_cup_live_ttl() { return max( 30, (int) get_option( 'sf_cup_live_secs', 120 ) ); }
/** ¿Datos de ejemplo? (ajuste global o atributo demo="si"). */
function sf_cup_demo() { return ! empty( $GLOBALS['sf_cup_demo'] ) || sf_demo(); }

/** ¿El valor de un atributo significa «sí»? */
function sf_cup_yes( $v ) {
	return in_array( strtolower( trim( (string) $v ) ), array( 'si', 'sí', '1', 'true', 'yes', 'on' ), true );
}
/** ¿El valor de un atributo significa «no»? */
function sf_cup_no( $v ) {
	return in_array( strtolower( trim( (string) $v ) ), array( 'no', '0', 'false', 'off', 'oculto', 'none' ), true );
}

/**
 * Atributos comunes a todos los shortcodes de copa. Fija liga, temporada,
 * modo demo y tema de color, y devuelve los atributos resueltos con
 * '_class' = clases del contenedor.
 */
function sf_cup_atts( $atts, $extra, $tag ) {
	$base = array( 'equipo' => '', 'liga' => '', 'temporada' => '', 'titulo' => '', 'demo' => '', 'ancho' => '' );
	$a = shortcode_atts( array_merge( $base, $extra ), $atts, $tag );

	$GLOBALS['sf_cup_league'] = (int) $a['liga'];
	$GLOBALS['sf_cup_season'] = (string) $a['temporada'];
	$GLOBALS['sf_cup_demo']   = sf_cup_yes( $a['demo'] );

	if ( trim( (string) $a['equipo'] ) !== '' ) {
		sf_set_team( $a['equipo'] );
		$a['_class'] = sf_theme_class();
	} else {
		$GLOBALS['sf_current'] = 'santafe';
		$a['_class'] = 'sfh sfh--copa';
	}
	if ( ! in_array( strtolower( trim( (string) $a['ancho'] ) ), array( 'estrecho', 'angosto' ), true ) ) {
		$a['_class'] .= ' sfh--wide';
	}
	return $a;
}

/** Cabecera de sección: «TÍTULO · aux» + zona derecha (pestañas, notas…). */
function sf_cup_head( $a, $default_title, $aux = '', $right_html = '' ) {
	$t = trim( (string) $a['titulo'] );
	if ( sf_cup_no( $t ) ) { return ''; }
	if ( $t === '' ) { $t = $default_title; }
	if ( $t === '' ) { return ''; }
	return '<div class="sfc-h"><h3>' . esc_html( $t )
		. ( $aux !== '' ? ' <em>' . esc_html( $aux ) . '</em>' : '' ) . '</h3>'
		. ( $right_html !== '' ? '<div class="sfc-h-aux">' . $right_html . '</div>' : '' )
		. '</div>';
}

/** Bloque de «sin datos» con la cabecera de la sección. */
function sf_cup_empty( $a, $title, $msg ) {
	return sf_styles() . sf_cup_styles() . sf_demo_flag() . '<div class="' . esc_attr( $a['_class'] ) . '">'
		. sf_cup_head( $a, $title ) . '<div class="sfh-state">' . esc_html( $msg ) . '</div></div>';
}

/* ---------- Normalización de nombres, colores e iniciales ---------- */

function sf_cup_norm( $s ) {
	$s = strtolower( trim( (string) $s ) );
	$s = strtr( $s, array(
		'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
		'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u',
		'â' => 'a', 'ê' => 'e', 'î' => 'i', 'ô' => 'o', 'û' => 'u',
	) );
	return trim( preg_replace( '/\s+/', ' ', $s ) );
}

/** Nombre de equipo para el diseño de la copa (más largo que sf_name). */
function sf_cup_name( $raw ) {
	$n = sf_cup_norm( $raw );
	if ( $n === '' ) { return ''; }
	$map = apply_filters( 'sf_cup_names', array(
		'independiente santa fe'  => 'Santa Fe',
		'santa fe'                => 'Santa Fe',
		'independiente medellin'  => 'Ind. Medellín',
		'medellin'                => 'Ind. Medellín',
		'atletico nacional'       => 'Atlético Nacional',
		'america de cali'         => 'América de Cali',
		'deportes tolima'         => 'Deportes Tolima',
		'deportivo cali'          => 'Deportivo Cali',
		'atletico junior'         => 'Junior',
		'junior'                  => 'Junior',
		'alianza de valledupar'   => 'Alianza',
		'jaguares de cordoba'     => 'Jaguares',
		'atletico bucaramanga'    => 'Bucaramanga',
		'deportivo pereira'       => 'Pereira',
		'deportivo pasto'         => 'Pasto',
		'aguilas doradas'         => 'Águilas Doradas',
		'rionegro'                => 'Águilas Doradas',
		'union magdalena'         => 'Unión Magdalena',
		'boyaca chico'            => 'Boyacá Chicó',
		'patriotas'               => 'Patriotas',
		'internacional de bogota' => 'Internacional',
		'real cundinamarca'       => 'Real Cundinamarca',
		'deportes quindio'        => 'Quindío',
		'la equidad'              => 'La Equidad',
		'once caldas'             => 'Once Caldas',
		'millonarios'             => 'Millonarios',
		'llaneros'                => 'Llaneros',
		'envigado'                => 'Envigado',
		'fortaleza'               => 'Fortaleza',
		'barranquilla'            => 'Barranquilla FC',
	) );
	foreach ( $map as $k => $v ) { if ( strpos( $n, $k ) !== false ) { return $v; } }
	return (string) $raw;
}

/** Color del equipo para los círculos y puntos del diseño. */
function sf_cup_color( $name ) {
	$n = sf_cup_norm( $name );
	if ( $n === '' ) { return '#9AA4B2'; }
	$map = apply_filters( 'sf_cup_colors', array(
		'santa fe' => '#D4111E', 'millonarios' => '#12377E', 'atletico nacional' => '#0B7A3B',
		'deportivo cali' => '#0B6B33', 'medellin' => '#9E1B32', 'junior' => '#E1211F',
		'america' => '#E32219', 'tolima' => '#C79A05', 'once caldas' => '#8A8F98',
		'pasto' => '#1B49B8', 'pereira' => '#E4B012', 'bucaramanga' => '#E8B10A',
		'equidad' => '#0E7C3A', 'envigado' => '#F2A900', 'union magdalena' => '#0B4EA2',
		'alianza' => '#C8102E', 'fortaleza' => '#16305C', 'boyaca chico' => '#0E6B3D',
		'aguilas' => '#E4B012', 'rionegro' => '#E4B012', 'jaguares' => '#1D3F94',
		'quindio' => '#C8102E', 'patriotas' => '#D62828', 'barranquilla' => '#E31B23',
		'real cundinamarca' => '#1B49B8', 'internacional' => '#C8102E', 'llaneros' => '#3B4350',
		'nacional' => '#0B7A3B', 'cali' => '#0B6B33',
	) );
	foreach ( $map as $k => $v ) { if ( strpos( $n, $k ) !== false ) { return $v; } }
	return '#6B7280';
}

/** Iniciales (3 letras) del equipo. */
function sf_cup_abbr( $name ) {
	$n = sf_cup_norm( $name );
	if ( $n === '' ) { return '—'; }
	$map = apply_filters( 'sf_cup_abbr', array(
		'santa fe' => 'SFE', 'millonarios' => 'MIL', 'atletico nacional' => 'NAC',
		'deportivo cali' => 'CAL', 'medellin' => 'DIM', 'junior' => 'JUN', 'america' => 'AME',
		'tolima' => 'TOL', 'once caldas' => 'ONC', 'pasto' => 'PAS', 'pereira' => 'PER',
		'bucaramanga' => 'BUC', 'equidad' => 'EQU', 'envigado' => 'ENV', 'union magdalena' => 'UMA',
		'alianza' => 'ALI', 'fortaleza' => 'FOR', 'boyaca chico' => 'CHI', 'aguilas' => 'AGD',
		'rionegro' => 'AGD', 'jaguares' => 'JAG', 'quindio' => 'QUI', 'patriotas' => 'PAT',
		'barranquilla' => 'BFC', 'real cundinamarca' => 'RCU', 'internacional' => 'INT',
		'llaneros' => 'LLA', 'nacional' => 'NAC', 'cali' => 'CAL',
	) );
	foreach ( $map as $k => $v ) { if ( strpos( $n, $k ) !== false ) { return $v; } }
	$parts = preg_split( '/\s+/', $n );
	$last  = is_array( $parts ) ? (string) end( $parts ) : $n;
	$cut   = function_exists( 'mb_substr' ) ? mb_substr( $last, 0, 3 ) : substr( $last, 0, 3 );
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $cut ) : strtoupper( $cut );
}

/** Iniciales de un jugador (círculo de la tabla de goleadores). */
function sf_cup_initials( $name ) {
	$parts = preg_split( '/\s+/', trim( (string) $name ) );
	$ini   = '';
	if ( is_array( $parts ) ) {
		foreach ( $parts as $p ) {
			if ( $p === '' ) { continue; }
			$ini .= function_exists( 'mb_substr' ) ? mb_substr( $p, 0, 1 ) : substr( $p, 0, 1 );
			if ( function_exists( 'mb_strlen' ) ? mb_strlen( $ini ) >= 2 : strlen( $ini ) >= 2 ) { break; }
		}
	}
	if ( $ini === '' ) { $ini = '?'; }
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $ini ) : strtoupper( $ini );
}

/* ---------- Equipos de un partido ---------- */

function sf_cup_side( $ev, $which ) {
	$p = ( $which === 'home' ) ? 'Home' : 'Away';
	return array(
		'id'    => (int) ( $ev[ 'id' . $p . 'Team' ] ?? 0 ),
		'name'  => (string) ( $ev[ 'str' . $p . 'Team' ] ?? '' ),
		'badge' => (string) ( $ev[ 'str' . $p . 'TeamBadge' ] ?? '' ),
	);
}
function sf_cup_key_of( $side ) {
	return ( (int) $side['id'] > 0 ) ? 'i' . (int) $side['id'] : 'n' . md5( sf_cup_norm( $side['name'] ) );
}
function sf_cup_same( $a, $b ) { return sf_cup_key_of( $a ) === sf_cup_key_of( $b ); }
function sf_cup_pair_key( $a, $b ) {
	$k = array( sf_cup_key_of( $a ), sf_cup_key_of( $b ) );
	sort( $k );
	return implode( '~', $k );
}

/* ---------- Estado de un partido ---------- */

/** ¿Se juega/jugó? (descarta aplazados y cancelados sin marcador). */
function sf_cup_playable( $ev ) {
	if ( sf_ev_finished( $ev ) ) { return true; }
	if ( strtolower( (string) ( $ev['strPostponed'] ?? 'no' ) ) === 'yes' ) { return false; }
	$st = strtoupper( trim( (string) ( $ev['strStatus'] ?? '' ) ) );
	return ! in_array( $st, array( 'CANC', 'PST', 'ABD', 'SUSP', 'AW', 'WO' ), true );
}
/** ¿Está en juego ahora mismo? */
function sf_cup_is_live( $ev ) {
	$st = strtoupper( trim( (string) ( $ev['strStatus'] ?? '' ) ) );
	if ( in_array( $st, array( '1H', '2H', 'HT', 'ET', 'BT', 'LIVE', 'INPLAY' ), true ) ) { return true; }
	if ( preg_match( '/^\d{1,3}$/', $st ) ) { return true; }
	if ( in_array( $st, array( 'FT', 'AET', 'PEN', 'AP', 'CANC', 'PST', 'ABD' ), true ) ) { return false; }
	if ( sf_ev_finished( $ev ) ) { return false; }
	$ts = sf_ev_ts( $ev );
	if ( ! $ts ) { return false; }
	return ( time() >= $ts && time() <= $ts + (int) ( 2.5 * HOUR_IN_SECONDS ) );
}
/** Minuto aproximado del partido en vivo (null = entretiempo/desconocido). */
function sf_cup_minute( $ev ) {
	$st = strtoupper( trim( (string) ( $ev['strStatus'] ?? '' ) ) );
	if ( preg_match( '/^(\d{1,3})/', $st, $m ) ) { return (int) $m[1]; }
	if ( $st === 'HT' ) { return null; }
	$ts = sf_ev_ts( $ev );
	if ( ! $ts ) { return null; }
	$min = (int) floor( ( time() - $ts ) / MINUTE_IN_SECONDS );
	if ( $min < 0 ) { return null; }
	return min( 90, $min );
}
/** Penales del partido, si los hubo: array(local, visitante) o null. */
function sf_cup_pens( $ev ) {
	$h = $ev['intHomeScoreExtra'] ?? null;
	$a = $ev['intAwayScoreExtra'] ?? null;
	if ( $h === null || $h === '' || $a === null || $a === '' ) { return null; }
	if ( (int) $h === (int) $a ) { return null; }
	$st = strtoupper( trim( (string) ( $ev['strStatus'] ?? '' ) ) );
	if ( in_array( $st, array( 'PEN', 'AP' ), true ) ) { return array( (int) $h, (int) $a ); }
	if ( $st !== '' && ! in_array( $st, array( 'FT', 'AET' ), true ) ) { return null; }
	// Sin estado explícito de penales: solo valen si el partido terminó igualado
	// (si no, esos campos son el marcador del tiempo extra, no la tanda).
	if ( ! sf_ev_finished( $ev ) || (int) $ev['intHomeScore'] !== (int) $ev['intAwayScore'] ) { return null; }
	return array( (int) $h, (int) $a );
}
/** Goleadores del partido, si la API los trae. */
function sf_cup_goal_details( $ev ) {
	$out = array();
	foreach ( array( 'strHomeGoalDetails' => 'home', 'strAwayGoalDetails' => 'away' ) as $field => $side ) {
		$raw = trim( (string) ( $ev[ $field ] ?? '' ) );
		if ( $raw === '' ) { continue; }
		foreach ( explode( ';', $raw ) as $chunk ) {
			$chunk = trim( $chunk );
			if ( $chunk === '' ) { continue; }
			$min = ''; $player = $chunk;
			if ( preg_match( '/^(\d{1,3})\x27?\s*[:\-]?\s*(.+)$/u', $chunk, $m ) ) {
				$min = $m[1]; $player = trim( $m[2] );
			} elseif ( preg_match( '/^(.+?)\s+(\d{1,3})\x27\s*$/u', $chunk, $m ) ) {
				$player = trim( $m[1] ); $min = $m[2];
			}
			$player = trim( $player, " :-\x27" );
			if ( $player === '' ) { continue; }
			$out[] = array( 'side' => $side, 'player' => $player, 'minute' => $min );
		}
	}
	return $out;
}

/* ---------- Fases ---------- */

/** Datos de una ronda: clave, etiqueta, orden y si es eliminación directa. */
function sf_cup_stage( $round ) {
	$round = (int) $round;
	$map = apply_filters( 'sf_cup_stages', array(
		200 => array( 'final', 'Final', 'Final', 90 ),
		180 => array( 'final-po', 'Final del play-off', 'Final PO', 88 ),
		150 => array( 'semis', 'Semifinales', 'Semifinal', 80 ),
		170 => array( 'semis-po', 'Semifinales del play-off', 'Semi PO', 78 ),
		125 => array( 'cuartos', 'Cuartos de final', 'Cuartos', 70 ),
		160 => array( 'repechaje', 'Repechaje', 'Repechaje', 65 ),
		16  => array( 'octavos', 'Octavos de final', 'Octavos', 60 ),
		32  => array( 'dieciseisavos', 'Dieciseisavos de final', 'Dieciseisavos', 50 ),
	) );
	if ( isset( $map[ $round ] ) ) {
		$m = $map[ $round ];
		return array( 'round' => $round, 'key' => $m[0], 'label' => $m[1], 'short' => $m[2], 'order' => (int) $m[3], 'ko' => true );
	}
	$fecha = sprintf( __( 'Fecha %d', 'hub-santa-fe' ), $round );
	return array( 'round' => $round, 'key' => 'fecha-' . $round, 'label' => $fecha, 'short' => $fecha, 'order' => $round, 'ko' => false );
}
/** Slug de fase ("cuartos", "semis"…) → número de ronda. */
function sf_cup_round_of( $slug ) {
	$slug = sf_cup_norm( $slug );
	$alias = array(
		'final' => 200, 'gran final' => 200, 'semis' => 150, 'semifinal' => 150, 'semifinales' => 150,
		'cuartos' => 125, 'cuartos de final' => 125, 'octavos' => 16, 'octavos de final' => 16,
		'dieciseisavos' => 32, 'repechaje' => 160, 'grupos' => 0, 'fase de grupos' => 0,
	);
	if ( isset( $alias[ $slug ] ) ) { return $alias[ $slug ]; }
	return (int) $slug;
}

/* ---------- Pozo de partidos ---------- */

/** Rondas que se consultan en la API para armar el torneo. */
function sf_cup_rounds() {
	return apply_filters( 'sf_cup_rounds', array( 1, 2, 3, 4, 5, 6, 7, 8, 32, 16, 160, 125, 150, 170, 180, 200 ) );
}

/** Todos los partidos del torneo (ordenados por fecha, sin duplicados). */
function sf_cup_pool() {
	static $memo = array();
	$key = sf_cup_league() . '|' . sf_cup_season() . '|' . ( sf_cup_demo() ? 'demo' : 'api' );
	if ( isset( $memo[ $key ] ) ) { return $memo[ $key ]; }

	$evs = sf_cup_demo() ? sf_cup_demo_pool() : sf_cup_fetch_pool();
	$evs = sf_cup_dedupe( $evs );
	usort( $evs, function( $x, $y ) { return sf_ev_ts( $x ) <=> sf_ev_ts( $y ); } );

	$memo[ $key ] = $evs;
	return $evs;
}

/** Descarga las rondas del torneo desde TheSportsDB. */
function sf_cup_fetch_pool() {
	$L = sf_cup_league();
	$S = sf_cup_season();
	$hoy = wp_date( 'Y-m-d' );
	$out = array(); $rondas_hoy = array();

	foreach ( sf_cup_rounds() as $r ) {
		$d = sf_api_get( '/eventsround.php?id=' . (int) $L . '&r=' . (int) $r . '&s=' . rawurlencode( $S ), sf_ttl() );
		if ( is_wp_error( $d ) || empty( $d['events'] ) || ! is_array( $d['events'] ) ) { continue; }
		foreach ( $d['events'] as $ev ) {
			if ( (int) ( $ev['idLeague'] ?? 0 ) !== $L ) { continue; }
			$out[ (string) ( $ev['idEvent'] ?? wp_rand() ) ] = $ev;
			if ( (string) ( $ev['dateEvent'] ?? '' ) === $hoy ) { $rondas_hoy[ (int) $r ] = true; }
		}
	}
	// Los partidos de hoy se refrescan con caché corta para el marcador en vivo.
	foreach ( array_keys( $rondas_hoy ) as $r ) {
		$d = sf_api_get( '/eventsround.php?id=' . (int) $L . '&r=' . (int) $r . '&s=' . rawurlencode( $S ), sf_cup_live_ttl(), true, 'live' );
		if ( is_wp_error( $d ) || empty( $d['events'] ) || ! is_array( $d['events'] ) ) { continue; }
		foreach ( $d['events'] as $ev ) {
			if ( (int) ( $ev['idLeague'] ?? 0 ) !== $L ) { continue; }
			$out[ (string) ( $ev['idEvent'] ?? wp_rand() ) ] = $ev;
		}
	}
	return array_values( $out );
}

/**
 * Refresco en segundo plano. Armar el torneo son ~16 peticiones a la API;
 * con esto las hace el cron cuando la caché caduca y no el primer visitante.
 */
add_action( 'init', function() {
	if ( ! wp_next_scheduled( 'sf_cup_prime' ) ) {
		wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', 'sf_cup_prime' );
	}
} );
add_action( 'sf_cup_prime', function() {
	$GLOBALS['sf_cup_league'] = 0;
	$GLOBALS['sf_cup_season'] = '';
	$GLOBALS['sf_cup_demo']   = false;
	sf_cup_fetch_pool();
} );
register_deactivation_hook( __FILE__, function() {
	$ts = wp_next_scheduled( 'sf_cup_prime' );
	if ( $ts ) { wp_unschedule_event( $ts, 'sf_cup_prime' ); }
} );

/** Quita aplazados/cancelados y colapsa el mismo partido repetido. */
function sf_cup_dedupe( $evs ) {
	$best = array();
	foreach ( $evs as $ev ) {
		if ( ! sf_cup_playable( $ev ) ) { continue; }
		// La clave usa la pareja sin orden: la API a veces publica el mismo
		// partido dos veces con local y visitante intercambiados.
		$k = (int) ( $ev['intRound'] ?? 0 ) . '|'
			. sf_cup_pair_key( sf_cup_side( $ev, 'home' ), sf_cup_side( $ev, 'away' ) )
			. '|' . (string) ( $ev['dateEvent'] ?? '' );
		if ( ! isset( $best[ $k ] ) || sf_cup_ev_weight( $ev ) > sf_cup_ev_weight( $best[ $k ] ) ) { $best[ $k ] = $ev; }
	}
	return array_values( $best );
}
function sf_cup_ev_weight( $ev ) {
	$w = 0;
	if ( sf_ev_finished( $ev ) ) { $w += 4; }
	$st = strtoupper( trim( (string) ( $ev['strStatus'] ?? '' ) ) );
	if ( in_array( $st, array( 'FT', 'AET', 'PEN', 'AP' ), true ) ) { $w += 3; }
	if ( sf_cup_pens( $ev ) ) { $w += 1; }
	return $w;
}

/** Partidos de una ronda concreta. */
function sf_cup_round_events( $round ) {
	$out = array();
	foreach ( sf_cup_pool() as $ev ) {
		if ( (int) ( $ev['intRound'] ?? 0 ) === (int) $round ) { $out[] = $ev; }
	}
	return $out;
}
/** Rondas presentes en el torneo, ordenadas por avance de fase. */
function sf_cup_rounds_present( $only_ko = false ) {
	$r = array();
	foreach ( sf_cup_pool() as $ev ) {
		$st = sf_cup_stage( $ev['intRound'] ?? 0 );
		if ( $only_ko && ! $st['ko'] ) { continue; }
		$r[ $st['round'] ] = $st['order'];
	}
	asort( $r );
	return array_keys( $r );
}

/* ---------- Llaves (ida y vuelta) ---------- */

/**
 * Llaves de una ronda de eliminación. Cada llave trae los dos equipos, el
 * partido en el que cada uno fue local, el global y el clasificado.
 */
function sf_cup_ties( $round ) {
	static $memo = array();
	$mk = sf_cup_league() . '|' . sf_cup_season() . '|' . ( sf_cup_demo() ? 'demo' : 'api' ) . '|' . (int) $round;
	if ( isset( $memo[ $mk ] ) ) { return $memo[ $mk ]; }

	$grupos = array();
	foreach ( sf_cup_round_events( $round ) as $ev ) {
		$k = sf_cup_pair_key( sf_cup_side( $ev, 'home' ), sf_cup_side( $ev, 'away' ) );
		if ( ! isset( $grupos[ $k ] ) ) { $grupos[ $k ] = array(); }
		$grupos[ $k ][] = $ev;
	}
	// Nº de partidos por llave en esta fase (1 = partido único, 2 = ida y vuelta).
	$esperados = 1;
	foreach ( $grupos as $legs ) { $esperados = max( $esperados, count( $legs ) ); }

	$out = array();
	foreach ( $grupos as $k => $legs ) {
		usort( $legs, function( $x, $y ) { return sf_ev_ts( $x ) <=> sf_ev_ts( $y ); } );
		$out[] = sf_cup_tie_build( $k, $legs, $esperados );
	}
	usort( $out, function( $x, $y ) { return $x['ts'] <=> $y['ts']; } );

	$memo[ $mk ] = $out;
	return $out;
}

function sf_cup_tie_build( $key, $legs, $esperados ) {
	$first = $legs[0];
	$sides = array( sf_cup_side( $first, 'home' ), sf_cup_side( $first, 'away' ) );
	$agg   = array( 0, 0 );
	$pens  = null; $jugados = 0; $live = false; $next = null; $ultimo = 0;

	foreach ( $legs as $ev ) {
		$home_es_A = sf_cup_same( sf_cup_side( $ev, 'home' ), $sides[0] );
		if ( sf_ev_finished( $ev ) ) {
			$hs = (int) $ev['intHomeScore']; $as = (int) $ev['intAwayScore'];
			$agg[0] += $home_es_A ? $hs : $as;
			$agg[1] += $home_es_A ? $as : $hs;
			$jugados++;
			$ultimo = max( $ultimo, sf_ev_ts( $ev ) );
			$p = sf_cup_pens( $ev );
			if ( $p ) { $pens = $home_es_A ? $p : array( $p[1], $p[0] ); }
		} elseif ( $next === null || sf_ev_ts( $ev ) < sf_ev_ts( $next ) ) {
			$next = $ev;
		}
		if ( sf_cup_is_live( $ev ) ) { $live = true; }
	}

	// Partido en el que cada equipo fue local (así se lee el marcador del diseño).
	$por_local = array( null, null );
	foreach ( $legs as $ev ) {
		$h = sf_cup_side( $ev, 'home' );
		foreach ( $sides as $i => $s ) {
			if ( sf_cup_same( $h, $s ) && $por_local[ $i ] === null ) { $por_local[ $i ] = $ev; }
		}
	}

	$winner = null;
	if ( $jugados >= $esperados && $jugados > 0 && $next === null ) {
		if ( $agg[0] !== $agg[1] ) {
			$winner = ( $agg[0] > $agg[1] ) ? 0 : 1;
		} elseif ( $pens ) {
			$winner = ( $pens[0] > $pens[1] ) ? 0 : ( ( $pens[1] > $pens[0] ) ? 1 : null );
		}
	}

	return array(
		'key'       => $key,
		'sides'     => $sides,
		'legs'      => $legs,
		'home_leg'  => $por_local,
		'agg'       => $agg,
		'pens'      => $pens,
		'jugados'   => $jugados,
		'esperados' => $esperados,
		'winner'    => $winner,
		'live'      => $live,
		'next'      => $next,
		'ts'        => sf_ev_ts( $first ),
		'ultimo'    => $ultimo,
	);
}

/** Índice (1 = ida, 2 = vuelta) de un partido dentro de su llave. */
function sf_cup_leg_index( $ev, $ties ) {
	foreach ( $ties as $t ) {
		foreach ( $t['legs'] as $i => $leg ) {
			if ( (string) ( $leg['idEvent'] ?? '' ) === (string) ( $ev['idEvent'] ?? '' ) ) {
				return ( count( $t['legs'] ) > 1 ) ? $i + 1 : 0;
			}
		}
	}
	return 0;
}
/** Marca de tiempo central de una ronda (para deducir ida/vuelta). */
function sf_cup_round_mid_ts( $round ) {
	static $memo = array();
	$mk = sf_cup_league() . '|' . sf_cup_season() . '|' . ( sf_cup_demo() ? 'demo' : 'api' ) . '|' . (int) $round;
	if ( isset( $memo[ $mk ] ) ) { return $memo[ $mk ]; }
	$ts = array();
	foreach ( sf_cup_round_events( $round ) as $ev ) {
		$t = sf_ev_ts( $ev );
		if ( $t ) { $ts[] = $t; }
	}
	sort( $ts );
	$memo[ $mk ] = $ts ? $ts[ (int) floor( ( count( $ts ) - 1 ) / 2 ) ] : 0;
	return $memo[ $mk ];
}

/**
 * 1 = ida, 2 = vuelta, 0 = partido único. Si a una llave le falta un partido
 * (aplazado o todavía sin publicar), se deduce por la fecha dentro de la ronda.
 */
function sf_cup_ev_leg( $ev ) {
	$st = sf_cup_stage( $ev['intRound'] ?? 0 );
	if ( ! $st['ko'] ) { return 0; }
	$ties = sf_cup_ties( $st['round'] );
	$max  = 1;
	foreach ( $ties as $t ) { $max = max( $max, count( $t['legs'] ) ); }
	foreach ( $ties as $t ) {
		$n = count( $t['legs'] );
		foreach ( $t['legs'] as $i => $leg ) {
			if ( (string) ( $leg['idEvent'] ?? '' ) !== (string) ( $ev['idEvent'] ?? '' ) ) { continue; }
			if ( $n > 1 ) { return $i + 1; }
			if ( $max > 1 ) {
				$mid = sf_cup_round_mid_ts( $st['round'] );
				return ( $mid && sf_ev_ts( $ev ) > $mid ) ? 2 : 1;
			}
			return 0;
		}
	}
	return 0;
}

/** «Semifinal · Ida», «Cuartos de final · Vuelta», «Fecha 3»… */
function sf_cup_ev_stage_label( $ev, $largo = true ) {
	$st = sf_cup_stage( $ev['intRound'] ?? 0 );
	$out = $largo ? $st['label'] : $st['short'];
	$leg = sf_cup_ev_leg( $ev );
	if ( $leg === 1 ) { $out .= ' · ' . __( 'Ida', 'hub-santa-fe' ); }
	if ( $leg === 2 ) { $out .= ' · ' . __( 'Vuelta', 'hub-santa-fe' ); }
	return $out;
}

/* ---------- Fase de grupos ---------- */

/** Mapa editorial de grupos: «A: Equipo 1, Equipo 2, …» por línea. */
function sf_cup_group_option() {
	$raw = (string) get_option( 'sf_cup_grupos', '' );
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
		$line = trim( $line );
		if ( $line === '' || strpos( $line, ':' ) === false ) { continue; }
		list( $g, $teams ) = explode( ':', $line, 2 );
		$g = strtoupper( trim( str_ireplace( array( 'grupo', 'group' ), '', $g ) ) );
		if ( $g === '' ) { continue; }
		foreach ( explode( ',', $teams ) as $t ) {
			$t = trim( $t );
			if ( $t !== '' ) { $out[ $g ][] = $t; }
		}
	}
	return $out;
}

/**
 * Tablas de la fase de grupos. Usa strGroup de la API; si viene vacío,
 * el mapa editorial de los ajustes; y si tampoco hay, una única tabla.
 */
function sf_cup_groups() {
	$fase = array();
	foreach ( sf_cup_pool() as $ev ) {
		$st = sf_cup_stage( $ev['intRound'] ?? 0 );
		if ( $st['ko'] ) { continue; }
		$fase[] = $ev;
	}
	if ( empty( $fase ) ) { return array(); }

	$mapa = sf_cup_group_option();
	$por_equipo = array();
	foreach ( $mapa as $g => $teams ) {
		foreach ( $teams as $t ) { $por_equipo[ sf_cup_norm( $t ) ] = $g; }
	}

	$grupos = array();
	foreach ( $fase as $ev ) {
		$g = trim( (string) ( $ev['strGroup'] ?? '' ) );
		if ( $g !== '' ) {
			$g = strtoupper( trim( str_ireplace( array( 'group', 'grupo' ), '', $g ) ) );
		} elseif ( $por_equipo ) {
			$g = sf_cup_group_lookup( $ev, $por_equipo );
		}
		if ( $g === '' ) { $g = '—'; }
		$grupos[ $g ][] = $ev;
	}
	ksort( $grupos );

	$out = array();
	foreach ( $grupos as $g => $evs ) {
		$out[ $g ] = array(
			'grupo'    => $g,
			'rows'     => sf_cup_standings( $evs ),
			'cerrado'  => sf_cup_all_finished( $evs ),
			'partidos' => count( $evs ),
		);
	}
	return $out;
}

/** Grupo de un partido según el mapa editorial (por nombre de equipo). */
function sf_cup_group_lookup( $ev, $por_equipo ) {
	foreach ( array( 'strHomeTeam', 'strAwayTeam' ) as $f ) {
		$n = sf_cup_norm( $ev[ $f ] ?? '' );
		if ( $n === '' ) { continue; }
		foreach ( $por_equipo as $team => $g ) {
			if ( $team !== '' && ( $n === $team || strpos( $n, $team ) !== false || strpos( $team, $n ) !== false ) ) { return $g; }
		}
	}
	return '';
}
function sf_cup_all_finished( $evs ) {
	foreach ( $evs as $ev ) { if ( ! sf_ev_finished( $ev ) ) { return false; } }
	return ! empty( $evs );
}

/** Tabla de posiciones (PJ, G, E, P, GF, GC, DG, PTS y últimos 5). */
function sf_cup_standings( $evs ) {
	$T = array();
	usort( $evs, function( $x, $y ) { return sf_ev_ts( $x ) <=> sf_ev_ts( $y ); } );
	foreach ( $evs as $ev ) {
		if ( ! sf_ev_finished( $ev ) ) { continue; }
		$hs = (int) $ev['intHomeScore']; $as = (int) $ev['intAwayScore'];
		sf_cup_stand_acc( $T, sf_cup_side( $ev, 'home' ), $hs, $as );
		sf_cup_stand_acc( $T, sf_cup_side( $ev, 'away' ), $as, $hs );
	}
	$rows = array_values( $T );
	usort( $rows, function( $x, $y ) {
		if ( $y['pts'] !== $x['pts'] ) { return $y['pts'] - $x['pts']; }
		$xd = $x['gf'] - $x['gc']; $yd = $y['gf'] - $y['gc'];
		if ( $yd !== $xd ) { return $yd - $xd; }
		if ( $y['gf'] !== $x['gf'] ) { return $y['gf'] - $x['gf']; }
		return strcmp( $x['name'], $y['name'] );
	} );
	$pos = 0;
	foreach ( $rows as $i => $r ) {
		$pos++;
		$rows[ $i ]['pos'] = $pos;
		$rows[ $i ]['dg']  = $r['gf'] - $r['gc'];
		$rows[ $i ]['form'] = array_slice( $r['form'], -5 );
	}
	return $rows;
}
function sf_cup_stand_acc( &$T, $side, $gf, $ga ) {
	$k = sf_cup_key_of( $side );
	if ( ! isset( $T[ $k ] ) ) {
		$T[ $k ] = array( 'id' => $side['id'], 'name' => $side['name'], 'badge' => $side['badge'],
			'pj' => 0, 'g' => 0, 'e' => 0, 'p' => 0, 'gf' => 0, 'gc' => 0, 'pts' => 0, 'form' => array() );
	}
	$T[ $k ]['pj']++;
	$T[ $k ]['gf'] += $gf;
	$T[ $k ]['gc'] += $ga;
	if ( $gf > $ga )      { $T[ $k ]['g']++; $T[ $k ]['pts'] += 3; $T[ $k ]['form'][] = 'w'; }
	elseif ( $gf === $ga ) { $T[ $k ]['e']++; $T[ $k ]['pts'] += 1; $T[ $k ]['form'][] = 'd'; }
	else                   { $T[ $k ]['p']++; $T[ $k ]['form'][] = 'l'; }
	if ( empty( $T[ $k ]['badge'] ) && ! empty( $side['badge'] ) ) { $T[ $k ]['badge'] = $side['badge']; }
}

/* ---------- Goleadores ---------- */

/**
 * Tabla de goleadores. Primero desde los goles que trae la API; si la
 * competencia no los publica, desde la lista editorial de los ajustes
 * («Jugador | Equipo | PJ | Asistencias | Goles» por línea).
 */
function sf_cup_scorers() {
	if ( sf_cup_demo() ) { return sf_cup_demo_scorers(); }
	$auto = sf_cup_scorers_from_events();
	if ( ! empty( $auto ) ) { return $auto; }
	return sf_cup_scorers_manual();
}

function sf_cup_scorers_from_events() {
	$P = array();
	foreach ( sf_cup_pool() as $ev ) {
		$goles = sf_cup_goal_details( $ev );
		if ( empty( $goles ) ) { continue; }
		foreach ( $goles as $g ) {
			$side = sf_cup_side( $ev, $g['side'] );
			$k = sf_cup_norm( $g['player'] ) . '|' . sf_cup_key_of( $side );
			if ( ! isset( $P[ $k ] ) ) {
				$P[ $k ] = array( 'player' => $g['player'], 'team' => $side['name'], 'pj' => array(), 'asis' => null, 'goles' => 0 );
			}
			$P[ $k ]['goles']++;
			$P[ $k ]['pj'][ (string) ( $ev['idEvent'] ?? '' ) ] = true;
		}
	}
	$out = array();
	foreach ( $P as $p ) {
		$p['pj'] = count( $p['pj'] );
		$out[] = $p;
	}
	usort( $out, function( $x, $y ) {
		if ( $y['goles'] !== $x['goles'] ) { return $y['goles'] - $x['goles']; }
		return strcmp( $x['player'], $y['player'] );
	} );
	return $out;
}

function sf_cup_scorers_manual() {
	$raw = (string) get_option( 'sf_cup_goleadores', '' );
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
		$line = trim( $line );
		if ( $line === '' || strpos( $line, '|' ) === false ) { continue; }
		$c = array_map( 'trim', explode( '|', $line ) );
		$n = count( $c );
		$row = array( 'player' => $c[0], 'team' => $c[1] ?? '', 'pj' => null, 'asis' => null, 'goles' => 0 );
		if ( $n >= 5 )      { $row['pj'] = (int) $c[2]; $row['asis'] = (int) $c[3]; $row['goles'] = (int) $c[4]; }
		elseif ( $n === 4 ) { $row['pj'] = (int) $c[2]; $row['goles'] = (int) $c[3]; }
		elseif ( $n === 3 ) { $row['goles'] = (int) $c[2]; }
		if ( $row['player'] === '' ) { continue; }
		$out[] = $row;
	}
	usort( $out, function( $x, $y ) {
		if ( $y['goles'] !== $x['goles'] ) { return $y['goles'] - $x['goles']; }
		return strcmp( $x['player'], $y['player'] );
	} );
	return $out;
}

/* ---------- Palmarés ---------- */

/**
 * Campeones del torneo. Sale de la lista editorial («Año | Campeón |
 * Subcampeón | Marcador» por línea) más el campeón de la temporada en
 * curso, que se deduce solo en cuanto la final queda definida.
 */
function sf_cup_palmares() {
	if ( sf_cup_demo() ) { return sf_cup_demo_palmares(); }
	$rows = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) get_option( 'sf_cup_palmares', '' ) ) as $line ) {
		$line = trim( $line );
		if ( $line === '' || strpos( $line, '|' ) === false ) { continue; }
		$c = array_map( 'trim', explode( '|', $line ) );
		if ( count( $c ) < 2 || $c[0] === '' || $c[1] === '' ) { continue; }
		$rows[ $c[0] ] = array( 'season' => $c[0], 'champ' => $c[1], 'runner' => $c[2] ?? '', 'score' => $c[3] ?? '' );
	}
	$actual = sf_cup_current_champion();
	if ( $actual && ! isset( $rows[ $actual['season'] ] ) ) { $rows[ $actual['season'] ] = $actual; }

	krsort( $rows );
	return array_values( $rows );
}

/** Campeón de la temporada en curso, si la final ya se jugó. */
function sf_cup_current_champion() {
	$rondas = array_reverse( sf_cup_rounds_present( true ) );
	foreach ( $rondas as $r ) {
		$st = sf_cup_stage( $r );
		if ( $st['key'] !== 'final' && $st['key'] !== 'final-po' ) { continue; }
		foreach ( sf_cup_ties( $r ) as $tie ) {
			if ( $tie['winner'] === null ) { continue; }
			$w = $tie['sides'][ $tie['winner'] ];
			$l = $tie['sides'][ $tie['winner'] === 0 ? 1 : 0 ];
			$score = $tie['agg'][0] . '–' . $tie['agg'][1];
			if ( $tie['winner'] === 1 ) { $score = $tie['agg'][1] . '–' . $tie['agg'][0]; }
			$score .= ' g.';
			if ( $tie['pens'] ) {
				$p = $tie['winner'] === 0 ? $tie['pens'] : array( $tie['pens'][1], $tie['pens'][0] );
				$score .= ' (' . $p[0] . '–' . $p[1] . ' pen.)';
			}
			return array( 'season' => sf_cup_season(), 'champ' => $w['name'], 'runner' => $l['name'], 'score' => $score );
		}
	}
	return null;
}

/** Ranking de títulos a partir del palmarés. */
function sf_cup_titles( $rows ) {
	$c = array();
	foreach ( $rows as $r ) {
		$k = sf_cup_norm( $r['champ'] );
		if ( $k === '' ) { continue; }
		if ( ! isset( $c[ $k ] ) ) { $c[ $k ] = array( 'name' => $r['champ'], 'n' => 0 ); }
		$c[ $k ]['n']++;
	}
	$out = array_values( $c );
	usort( $out, function( $x, $y ) {
		if ( $y['n'] !== $x['n'] ) { return $y['n'] - $x['n']; }
		return strcmp( $x['name'], $y['name'] );
	} );
	return $out;
}

/* ============================================================
 * 8) COPA — DATOS DE DEMOSTRACIÓN
 * ------------------------------------------------------------
 * Torneo de ejemplo (fase de grupos + octavos, cuartos, semis y
 * final) para previsualizar el diseño sin depender de la API.
 * Se activa con el «Modo demostración» de los ajustes o con
 * demo="si" en cualquier shortcode de copa.
 * ============================================================ */

/** Estadio habitual de cada equipo (solo para el modo demo). */
function sf_cup_demo_venue( $team ) {
	$v = array(
		'atletico nacional' => 'Atanasio Girardot', 'independiente medellin' => 'Atanasio Girardot',
		'millonarios' => 'El Campín', 'independiente santa fe' => 'El Campín',
		'deportivo cali' => 'Palmaseca', 'junior' => 'Metropolitano',
		'deportes tolima' => 'Manuel Murillo Toro', 'america de cali' => 'Pascual Guerrero',
		'once caldas' => 'Palogrande', 'deportivo pereira' => 'Hernán Ramírez Villegas',
		'atletico bucaramanga' => 'Américo Montanini', 'deportivo pasto' => 'La Libertad',
		'llaneros' => 'Bello Horizonte', 'envigado' => 'Polideportivo Sur',
		'boyaca chico' => 'La Independencia', 'fortaleza' => 'Metropolitano de Techo',
	);
	$n = sf_cup_norm( $team );
	if ( $n === '' ) { return ''; }
	foreach ( $v as $k => $s ) { if ( strpos( $n, $k ) !== false ) { return $s; } }
	return '';
}

/** Lleva una marca de tiempo de ejemplo a la hora habitual de juego (8 p. m.). */
function sf_cup_demo_kick( $ts, $hora = 20 ) {
	$dia = strtotime( gmdate( 'Y-m-d', $ts ) . ' ' . sprintf( '%02d', (int) $hora ) . ':00:00 UTC' );
	return $dia - (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
}

/** Un partido de ejemplo. */
function sf_cup_demo_ev( $id, $round, $home, $away, $hs, $as, $ts, $extra = array() ) {
	$ev = array(
		'idEvent'      => 'demo-' . $id,
		'idLeague'     => sf_cup_league(),
		'strLeague'    => 'Copa BetPlay',
		'strSeason'    => sf_cup_season(),
		'intRound'     => (string) $round,
		'strEvent'     => $home . ' vs ' . $away,
		'strHomeTeam'  => $home,
		'strAwayTeam'  => $away,
		'idHomeTeam'   => 0,
		'idAwayTeam'   => 0,
		'strHomeTeamBadge' => '',
		'strAwayTeamBadge' => '',
		'intHomeScore' => ( $hs === null ? null : (string) $hs ),
		'intAwayScore' => ( $as === null ? null : (string) $as ),
		'strTimestamp' => gmdate( 'Y-m-d\TH:i:s', $ts ),
		'dateEvent'    => wp_date( 'Y-m-d', $ts ),
		'strTime'      => gmdate( 'H:i:s', $ts ),
		'strVenue'     => sf_cup_demo_venue( $home ),
		'strStatus'    => ( $hs === null ? 'NS' : 'FT' ),
		'strPostponed' => 'no',
		'strGroup'     => null,
	);
	return array_merge( $ev, $extra );
}

/** Torneo completo de ejemplo. */
function sf_cup_demo_pool() {
	$now = time();
	$E   = array();
	$id  = 0;

	/* --- Fase de grupos: 4 grupos, todos contra todos ida y vuelta --- */
	$grupos = array(
		'A' => array( 'Atlético Nacional', 'Deportivo Cali', 'Deportivo Pasto', 'Llaneros' ),
		'B' => array( 'Millonarios', 'Junior', 'Once Caldas', 'Boyacá Chicó' ),
		'C' => array( 'Deportes Tolima', 'Independiente Santa Fe', 'Deportivo Pereira', 'Envigado' ),
		'D' => array( 'América de Cali', 'Independiente Medellín', 'Atlético Bucaramanga', 'Fortaleza' ),
	);
	// Plantilla de resultados: local, visitante y marcador (índices de equipo 0-3).
	$plantilla = array(
		array( 0, 3, 3, 0 ), array( 3, 0, 0, 2 ), array( 0, 1, 2, 1 ), array( 1, 0, 1, 1 ),
		array( 0, 2, 1, 1 ), array( 2, 0, 0, 2 ), array( 1, 2, 3, 0 ), array( 2, 1, 1, 0 ),
		array( 1, 3, 2, 1 ), array( 3, 1, 1, 1 ), array( 2, 3, 1, 1 ), array( 3, 2, 1, 1 ),
	);
	foreach ( $grupos as $g => $teams ) {
		foreach ( $plantilla as $i => $m ) {
			$fecha = (int) floor( $i / 2 ) + 1;                       // 12 partidos = 6 fechas
			$ts    = sf_cup_demo_kick( $now - ( 60 - ( $fecha - 1 ) * 8 ) * DAY_IN_SECONDS );
			$id++;
			$E[] = sf_cup_demo_ev( $id, $fecha, $teams[ $m[0] ], $teams[ $m[1] ], $m[2], $m[3], $ts, array( 'strGroup' => $g ) );
		}
	}

	/* --- Octavos de final (ida y vuelta) --- */
	$octavos = array(
		array( 'Atlético Nacional', 'Envigado' ),
		array( 'Deportivo Cali', 'Fortaleza' ),
		array( 'Millonarios', 'Boyacá Chicó' ),
		array( 'Junior', 'Once Caldas' ),
		array( 'Deportes Tolima', 'Llaneros' ),
		array( 'Independiente Santa Fe', 'Deportivo Pasto' ),
		array( 'América de Cali', 'Atlético Bucaramanga' ),
		array( 'Independiente Medellín', 'Deportivo Pereira' ),
	);
	foreach ( $octavos as $i => $par ) {
		$ida    = sf_cup_demo_kick( $now - ( 27 - ( $i % 4 ) ) * DAY_IN_SECONDS );
		$vuelta = sf_cup_demo_kick( $now - ( 20 - ( $i % 4 ) ) * DAY_IN_SECONDS );
		$id++; $E[] = sf_cup_demo_ev( $id, 16, $par[0], $par[1], 2, 0, $ida );
		$id++; $E[] = sf_cup_demo_ev( $id, 16, $par[1], $par[0], 1, 1, $vuelta );
	}

	/* --- Cuartos de final (los del diseño) --- */
	$cuartos = array(
		array( 'Atlético Nacional', 'Deportivo Cali', 2, 1, 1, 1, null ),
		array( 'Millonarios', 'Junior', 1, 0, 2, 2, null ),
		array( 'Deportes Tolima', 'Independiente Santa Fe', 3, 0, 1, 2, null ),
		array( 'Independiente Medellín', 'América de Cali', 0, 0, 1, 1, array( 4, 3 ) ),
	);
	foreach ( $cuartos as $i => $c ) {
		$ida    = sf_cup_demo_kick( $now - ( 13 - $i ) * DAY_IN_SECONDS );
		$vuelta = sf_cup_demo_kick( $now - ( 6 - $i ) * DAY_IN_SECONDS );
		$extra  = array();
		if ( $c[6] ) {
			// La vuelta se definió por penales (marcador del local primero).
			$extra = array( 'intHomeScoreExtra' => (string) $c[6][0], 'intAwayScoreExtra' => (string) $c[6][1], 'strStatus' => 'PEN' );
		}
		$id++; $E[] = sf_cup_demo_ev( $id, 125, $c[0], $c[1], $c[2], $c[3], $ida );
		$id++; $E[] = sf_cup_demo_ev( $id, 125, $c[1], $c[0], $c[4], $c[5], $vuelta, $extra );
	}

	/* --- Semifinales: una en vivo, la otra por jugarse --- */
	$id++; $E[] = sf_cup_demo_ev( $id, 150, 'Atlético Nacional', 'Millonarios', 2, 0, $now - 67 * MINUTE_IN_SECONDS, array( 'strStatus' => '67', 'strHomeGoalDetails' => "23':Alfredo Morelos;", 'strAwayGoalDetails' => '' ) );
	$id++; $E[] = sf_cup_demo_ev( $id, 150, 'Deportes Tolima', 'América de Cali', null, null, sf_cup_demo_kick( $now + 3 * DAY_IN_SECONDS ) );
	$id++; $E[] = sf_cup_demo_ev( $id, 150, 'Millonarios', 'Atlético Nacional', null, null, sf_cup_demo_kick( $now + 9 * DAY_IN_SECONDS, 19 ) );
	$id++; $E[] = sf_cup_demo_ev( $id, 150, 'América de Cali', 'Deportes Tolima', null, null, sf_cup_demo_kick( $now + 10 * DAY_IN_SECONDS ) );

	/* --- Final: fechas confirmadas, finalistas y horario por definir --- */
	$sin_hora = array( 'strTime' => '00:00:00' );
	$id++; $E[] = sf_cup_demo_ev( $id, 200, '', '', null, null, sf_cup_demo_kick( $now + 44 * DAY_IN_SECONDS, 12 ), $sin_hora );
	$id++; $E[] = sf_cup_demo_ev( $id, 200, '', '', null, null, sf_cup_demo_kick( $now + 51 * DAY_IN_SECONDS, 12 ), $sin_hora );

	return $E;
}

/** Goleadores de ejemplo. */
function sf_cup_demo_scorers() {
	$d = array(
		array( 'Alfredo Morelos', 'Atlético Nacional', 7, 2, 6 ),
		array( 'Leonardo Castro', 'Millonarios', 7, 1, 5 ),
		array( 'Adrián Ramos', 'América de Cali', 7, 3, 4 ),
		array( 'Hugo Rodallega', 'Independiente Santa Fe', 6, 0, 4 ),
		array( 'Gonzalo Lencina', 'Deportes Tolima', 7, 1, 3 ),
		array( 'Dayro Moreno', 'Once Caldas', 5, 1, 3 ),
	);
	$out = array();
	foreach ( $d as $r ) {
		$out[] = array( 'player' => $r[0], 'team' => $r[1], 'pj' => $r[2], 'asis' => $r[3], 'goles' => $r[4] );
	}
	return $out;
}

/** Palmarés de ejemplo. */
function sf_cup_demo_palmares() {
	$d = array(
		array( '2025', 'Independiente Medellín', 'Atlético Nacional', '2–1 g.' ),
		array( '2024', 'Atlético Nacional', 'América de Cali', '3–2 g.' ),
		array( '2023', 'Atlético Nacional', 'Millonarios', '3–1 g.' ),
		array( '2022', 'Millonarios', 'Junior', '3–2 g.' ),
		array( '2021', 'Atlético Nacional', 'Deportivo Pereira', '4–1 g.' ),
		array( '2020', 'Independiente Medellín', 'Deportes Tolima', '2–1 g.' ),
		array( '2019', 'Junior', 'Deportivo Pasto', '3–1 g.' ),
		array( '2018', 'Atlético Nacional', 'Once Caldas', '2–0 g.' ),
		array( '2017', 'Junior', 'Millonarios', '2–1 g.' ),
		array( '2016', 'Atlético Nacional', 'Junior', '3–2 g.' ),
		array( '2015', 'Deportes Tolima', 'Independiente Santa Fe', '2–1 g.' ),
		array( '2014', 'Independiente Santa Fe', 'Deportes Tolima', '3–2 g.' ),
		array( '2013', 'Millonarios', 'Atlético Nacional', '2–1 g.' ),
		array( '2012', 'Independiente Santa Fe', 'Atlético Bucaramanga', '2–0 g.' ),
		array( '2011', 'Deportes Tolima', 'Millonarios', '1–0 g.' ),
		array( '2010', 'Atlético Nacional', 'Independiente Santa Fe', '2–1 g.' ),
		array( '2009', 'Millonarios', 'Junior', '1–0 g.' ),
	);
	$out = array();
	foreach ( $d as $r ) {
		$out[] = array( 'season' => $r[0], 'champ' => $r[1], 'runner' => $r[2], 'score' => $r[3] );
	}
	return $out;
}

/* ============================================================
 * 9) COPA — ESTILOS Y PESTAÑAS
 * ============================================================ */
function sf_cup_styles() {
	static $done = false;
	if ( $done ) { return ''; }
	$done = true;
	ob_start(); ?>
<style id="sfc-css">
/* Tema propio de la copa: azul noche con acento rojo. */
.sfh--copa{--red:#101B33;--red-bg:#EEF1F6;--red-2:#D4111E}
.sfh--wide{max-width:1120px}

/* Cabecera de sección */
.sfc-h{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;border-bottom:3px solid var(--ink);padding-bottom:9px;margin:0 0 16px}
.sfc-h h3{margin:0;font-size:1.55rem;line-height:1;font-weight:900;text-transform:uppercase;letter-spacing:.005em;color:var(--ink)}
.sfc-h h3 em{font-style:normal;font-size:.68rem;font-weight:800;letter-spacing:.09em;color:var(--dim);margin-left:7px;vertical-align:2px}
.sfc-h-aux{display:flex;align-items:center;gap:4px;flex-wrap:wrap;font-size:.72rem;color:var(--dim);font-weight:600}
.sfc-note{font-size:.7rem;color:var(--dim);font-weight:600}
.sfc-note b{color:var(--ink)}

/* Pestañas */
.sfc-tab{appearance:none;-webkit-appearance:none;border:0;background:transparent;font:inherit;cursor:pointer;font-size:.72rem;font-weight:800;letter-spacing:.03em;color:var(--dim);padding:7px 12px;border-radius:8px;line-height:1.2}
.sfc-tab:hover{color:var(--ink)}
.sfc-tab[aria-selected="true"]{background:var(--ink);color:#fff}
.sfc-tab[disabled]{opacity:.32;cursor:default}
.sfc-pan[hidden]{display:none!important}

/* Piezas comunes */
.sfc-dot{width:14px;height:14px;border-radius:50%;flex:none;background:#9AA4B2;box-shadow:inset 0 0 0 1px rgba(0,0,0,.10)}
.sfc-dot--ph{background:transparent;border:2px dashed var(--line);box-shadow:none}
.sfc-crest{border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#fff;font-weight:900;letter-spacing:.02em;flex:none;box-shadow:inset 0 0 0 3px rgba(255,255,255,.35),0 0 0 2px rgba(16,24,40,.07)}
.sfc-crest--ph{background:transparent!important;color:var(--dim);border:2px dashed var(--line);box-shadow:none}
.sfc-card{background:var(--paper);border:1px solid var(--line);border-radius:14px;overflow:hidden;box-shadow:0 1px 3px rgba(16,24,40,.05)}
.sfc-empty{padding:18px;text-align:center;color:var(--dim);font-size:.82rem}

/* Partido destacado / en vivo */
.sfc-live-head{display:flex;justify-content:space-between;align-items:center;gap:10px;background:var(--mist);padding:9px 16px;font-size:.66rem;font-weight:800;letter-spacing:.09em;text-transform:uppercase;color:var(--dim)}
.sfc-live-head .on{color:var(--loss);display:inline-flex;align-items:center;gap:6px}
.sfc-live-head .on::before{content:"";width:7px;height:7px;border-radius:50%;background:var(--loss);animation:sfc-blink 1.4s infinite}
@keyframes sfc-blink{50%{opacity:.25}}
.sfc-live-body{display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:12px;padding:20px 16px}
.sfc-live-body .side{display:flex;flex-direction:column;align-items:center;gap:10px;text-align:center;min-width:0}
.sfc-live-body .side .nm{font-weight:800;font-size:.94rem;line-height:1.2}
.sfc-live-sc{text-align:center;min-width:120px}
.sfc-live-sc .n{font-size:2.3rem;font-weight:900;letter-spacing:-.02em;line-height:1;white-space:nowrap}
.sfc-live-sc .n small{font-size:1.3rem;color:var(--dim);margin:0 6px;font-weight:800}
.sfc-live-sc .hr{display:block;font-size:1.35rem;font-weight:900;line-height:1.1}
.sfc-live-sc .vn{display:block;font-size:.58rem;font-weight:800;letter-spacing:.11em;text-transform:uppercase;color:var(--dim);margin-top:7px}
.sfc-live-foot{display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap;border-top:1px solid var(--line);padding:11px 16px;font-size:.74rem;color:var(--dim);font-weight:600}
.sfc-live-foot .gl{display:inline-flex;align-items:center;gap:7px;min-width:0}
.sfc-live-foot a{color:var(--red-2);font-weight:800;text-decoration:none;white-space:nowrap}
.sfc-live-foot a:hover{text-decoration:underline}

/* Llave de eliminación */
.sfc-brk{display:grid;gap:18px;align-items:start}
.sfc-brk-col .cap{font-size:.62rem;font-weight:800;letter-spacing:.11em;text-transform:uppercase;color:var(--dim);text-align:center;margin:0 0 10px}
.sfc-tie{background:var(--paper);border:1px solid var(--line);border-radius:12px;margin-bottom:14px;overflow:hidden;box-shadow:0 1px 2px rgba(16,24,40,.04)}
.sfc-tie:last-child{margin-bottom:0}
.sfc-tie-row{display:flex;align-items:center;gap:10px;padding:11px 12px;font-size:.86rem}
.sfc-tie-row+.sfc-tie-row{border-top:1px solid var(--line)}
.sfc-tie-row .nm{flex:1;min-width:0;color:var(--dim);font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sfc-tie-row.win .nm{color:var(--ink);font-weight:800}
.sfc-tie-row .sc{font-weight:800;white-space:nowrap;color:var(--ink)}
.sfc-tie-row .sc.pend{color:var(--dim);font-weight:700}
.sfc-tie-row .ag{color:var(--dim);font-weight:600;font-size:.8rem;white-space:nowrap}
.sfc-tie-note{background:var(--mist);color:var(--dim);font-size:.68rem;font-weight:600;padding:7px 12px;border-top:1px solid var(--line)}
.sfc-brk-final{background:var(--ink);color:#fff;border-radius:14px;padding:24px 18px;text-align:center}
.sfc-brk-final .ttl{font-size:1.25rem;font-weight:900;text-transform:uppercase;letter-spacing:.02em;color:var(--gold);margin-bottom:16px}
.sfc-brk-final .pair{display:flex;align-items:center;justify-content:center;gap:14px;margin-bottom:16px}
.sfc-brk-final .pair .vs{font-weight:900;font-size:.8rem;opacity:.75}
.sfc-brk-final .pair .who{display:flex;flex-direction:column;align-items:center;gap:7px;font-size:.74rem;font-weight:700;max-width:120px}
.sfc-brk-final .when{font-size:.78rem;font-weight:600;opacity:.86;line-height:1.6}
.sfc-brk-foot{font-size:.72rem;color:var(--dim);font-weight:600;text-align:center;margin-top:12px;line-height:1.5}

/* Resultados */
.sfc-res .row{display:grid;grid-template-columns:92px minmax(0,1fr) auto minmax(0,1fr) 130px;align-items:center;gap:10px;padding:12px 16px;border-bottom:1px solid var(--line);font-size:.88rem}
.sfc-res .row:last-child{border-bottom:0}
.sfc-res .d{font-size:.74rem;color:var(--dim);font-weight:600;white-space:nowrap}
.sfc-res .h{display:flex;align-items:center;justify-content:flex-end;gap:9px;font-weight:700;min-width:0}
.sfc-res .a{display:flex;align-items:center;gap:9px;font-weight:700;min-width:0}
.sfc-res .h span.t,.sfc-res .a span.t{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sfc-res .sc{background:var(--ink);color:#fff;border-radius:8px;font-weight:900;padding:6px 13px;white-space:nowrap;text-align:center}
.sfc-res .sc.live{background:var(--loss)}
.sfc-res .v{font-size:.72rem;color:var(--dim);text-align:right;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}

/* Próximos partidos */
.sfc-nx{display:grid;gap:12px}
.sfc-nx .it{display:grid;grid-template-columns:54px minmax(0,1fr) auto;gap:14px;align-items:center;background:var(--paper);border:1px solid var(--line);border-radius:12px;padding:12px 14px;box-shadow:0 1px 2px rgba(16,24,40,.04)}
.sfc-nx .cal{text-align:center;line-height:1.08}
.sfc-nx .cal .w{display:block;font-size:.56rem;font-weight:900;letter-spacing:.1em;text-transform:uppercase;color:var(--red-2)}
.sfc-nx .cal .n{display:block;font-size:1.5rem;font-weight:900}
.sfc-nx .cal .m{display:block;font-size:.56rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--dim)}
.sfc-nx .mt{display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-weight:800;min-width:0}
.sfc-nx .mt .vs{color:var(--dim);font-weight:700;font-size:.78rem}
.sfc-nx .mt .tm{display:inline-flex;align-items:center;gap:7px;min-width:0}
.sfc-nx .sub{font-size:.72rem;color:var(--dim);font-weight:600;margin-top:4px}
.sfc-nx .rt{text-align:right}
.sfc-nx .rt .t{font-weight:800;font-size:.86rem;white-space:nowrap}
.sfc-nx .rt .tv{font-size:.7rem;color:var(--dim);font-weight:600;white-space:nowrap}

/* Goleadores */
.sfc-tbl{width:100%;border-collapse:collapse;font-size:.88rem}
.sfc-tbl th{font-size:.6rem;letter-spacing:.09em;text-transform:uppercase;color:var(--dim);font-weight:800;background:var(--mist);padding:10px;text-align:center;white-space:nowrap}
.sfc-tbl td{padding:10px;border-bottom:1px solid var(--line);text-align:center}
.sfc-tbl tr:last-child td{border-bottom:0}
.sfc-tbl th.l,.sfc-tbl td.l{text-align:left}
.sfc-sco .rk{font-weight:800;color:var(--red-2);width:34px}
.sfc-sco .pl{display:flex;align-items:center;gap:10px;min-width:0}
.sfc-sco .av{width:30px;height:30px;border-radius:50%;color:#fff;font-size:.62rem;font-weight:900;display:flex;align-items:center;justify-content:center;flex:none}
.sfc-sco .nm{font-weight:800;line-height:1.25}
.sfc-sco .tm{font-size:.72rem;color:var(--dim);font-weight:600}
.sfc-sco .g{font-size:1.05rem;font-weight:900}

/* Fase de grupos */
.sfc-grp .pos{font-weight:800;width:44px;padding-left:14px;box-shadow:inset 3px 0 0 var(--line)}
.sfc-grp tr.ok .pos{box-shadow:inset 3px 0 0 var(--win)}
.sfc-grp tr.out .pos{box-shadow:inset 3px 0 0 var(--loss)}
.sfc-grp .eq{display:flex;align-items:center;gap:10px;min-width:0}
.sfc-grp .eq .t{font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sfc-grp .dg.up{color:var(--win);font-weight:700}
.sfc-grp .dg.down{color:var(--loss);font-weight:700}
.sfc-grp .pts{font-weight:900}
.sfc-grp .frm{display:inline-flex;gap:4px;vertical-align:middle;margin-left:8px}
.sfc-grp .frm i{width:15px;height:15px;border-radius:3px;background:#D8DBE0;display:block}
.sfc-grp .frm i.w{background:var(--win)}
.sfc-grp .frm i.l{background:var(--loss)}
.sfc-lg{display:flex;gap:18px;flex-wrap:wrap;padding:10px 14px;font-size:.68rem;color:var(--dim);font-weight:600;border-top:1px solid var(--line)}
.sfc-lg span{display:inline-flex;align-items:center;gap:6px}
.sfc-lg i{width:9px;height:9px;border-radius:2px;display:block}

/* Palmarés */
.sfc-pal{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.45fr);gap:18px;align-items:start}
.sfc-pal .ttl{font-size:.62rem;font-weight:800;letter-spacing:.11em;text-transform:uppercase;color:var(--dim);padding:12px 14px;border-bottom:1px solid var(--line);background:var(--mist)}
.sfc-pal .row{display:flex;align-items:center;gap:11px;padding:11px 14px;border-bottom:1px solid var(--line);font-weight:700}
.sfc-pal .row:last-child{border-bottom:0}
.sfc-pal .row .n{margin-left:auto;font-weight:900;font-size:1.05rem;display:inline-flex;align-items:center;gap:8px}
.sfc-pal .row .n .cup{width:10px;height:8px;border-radius:2px;background:var(--gold);display:block}
.sfc-pal .yr{font-weight:900}
.sfc-pal .sub{color:var(--dim);font-weight:600}

/* Fases (navegación) */
.sfc-fases{display:flex;gap:9px;flex-wrap:wrap;margin:0 0 16px}
.sfc-fases a{display:inline-block;text-decoration:none;font-size:.76rem;font-weight:800;padding:9px 16px;border-radius:999px;border:1px solid var(--line);background:var(--paper);color:var(--text)}
.sfc-fases a.on{background:var(--gold);border-color:var(--gold);color:var(--ink)}

@media(max-width:900px){
.sfc-brk{grid-template-columns:1fr!important}
.sfc-pal{grid-template-columns:1fr}
.sfc-res .row{grid-template-columns:80px minmax(0,1fr) auto minmax(0,1fr);row-gap:4px}
.sfc-res .v{grid-column:2/5;text-align:left}
}
@media(max-width:640px){
.sfc-h h3{font-size:1.2rem}
.sfc-live-body{grid-template-columns:1fr auto 1fr;gap:6px;padding:16px 10px}
.sfc-live-sc .n{font-size:1.8rem}
.sfc-nx .it{grid-template-columns:46px minmax(0,1fr);row-gap:8px}
.sfc-nx .rt{grid-column:1/3;text-align:left;padding-left:60px}
.sfc-tbl{font-size:.8rem}
.sfc-tbl td,.sfc-tbl th{padding:8px 6px}
}
</style>
<script id="sfc-js">
(function(){
	if(window.__sfcTabs){return;}
	window.__sfcTabs=1;
	document.addEventListener("click",function(e){
		var b=e.target&&e.target.closest?e.target.closest(".sfc-tab"):null;
		if(!b||b.disabled){return;}
		var w=b.closest("[data-sfc-tabs]");
		if(!w){return;}
		var i=b.getAttribute("data-i");
		Array.prototype.forEach.call(w.querySelectorAll(".sfc-tab"),function(t){t.setAttribute("aria-selected",t===b?"true":"false");});
		Array.prototype.forEach.call(w.querySelectorAll(".sfc-pan"),function(p){p.hidden=(p.getAttribute("data-i")!==i);});
	});
})();
</script>
	<?php
	return ob_get_clean();
}

/** Pestañas: $items = array( array('label'=>…, 'disabled'=>bool), … ). */
function sf_cup_tabs_html( $uid, $items, $activo = 0 ) {
	$out = '';
	foreach ( $items as $i => $it ) {
		$out .= '<button type="button" class="sfc-tab" role="tab" data-i="' . (int) $i . '"'
			. ' aria-selected="' . ( $i === $activo ? 'true' : 'false' ) . '"'
			. ( ! empty( $it['disabled'] ) ? ' disabled' : '' )
			. ' aria-controls="' . esc_attr( $uid . '-' . $i ) . '">' . esc_html( $it['label'] ) . '</button>';
	}
	return $out ? '<div class="sfc-tabbar" role="tablist">' . $out . '</div>' : '';
}

/* ---------- Piezas visuales reutilizables ---------- */

/** Círculo con iniciales (o escudo real si logos="si"). */
function sf_cup_crest( $side, $size = 54, $logos = false ) {
	$name = trim( (string) $side['name'] );
	$px   = 'width:' . (int) $size . 'px;height:' . (int) $size . 'px;font-size:' . max( 10, (int) round( $size * 0.26 ) ) . 'px';
	if ( $name === '' ) {
		return '<span class="sfc-crest sfc-crest--ph" style="' . esc_attr( $px ) . '">' . esc_html( $side['ph'] ?? '?' ) . '</span>';
	}
	if ( $logos && ! empty( $side['badge'] ) ) { return sf_badge_img( $side['badge'], $size ); }
	return '<span class="sfc-crest" style="' . esc_attr( $px . ';background:' . sf_cup_color( $name ) ) . '">'
		. esc_html( sf_cup_abbr( $name ) ) . '</span>';
}
/** Punto de color del equipo. */
function sf_cup_dot( $name ) {
	$name = trim( (string) $name );
	if ( $name === '' ) { return '<span class="sfc-dot sfc-dot--ph"></span>'; }
	return '<span class="sfc-dot" style="background:' . esc_attr( sf_cup_color( $name ) ) . '"></span>';
}
/** Fecha corta con hora: «Jue 11 sep · 8:00 p. m.» (o «Por definir»). */
function sf_cup_when( $ev, $con_hora = true ) {
	$ts = sf_ev_ts( $ev );
	if ( ! $ts ) { return __( 'Por definir', 'hub-santa-fe' ); }
	$out = wp_date( 'D j M', $ts );
	if ( $con_hora && (string) ( $ev['strTime'] ?? '' ) !== '00:00:00' ) { $out .= ' · ' . wp_date( 'g:i a', $ts ); }
	return $out;
}

/* ============================================================
 * 10) COPA — SHORTCODES
 * ============================================================ */

/** Etiqueta de un equipo, con marcador de posición si aún no está definido. */
function sf_cup_side_label( $side, $ev, $which ) {
	$n = trim( (string) $side['name'] );
	if ( $n !== '' ) { return sf_cup_name( $n ); }
	return sprintf(
		/* translators: %s = SF1, SF2, CF1… */
		__( 'Ganador %s', 'hub-santa-fe' ),
		sf_cup_prev_ko_short( (int) ( $ev['intRound'] ?? 0 ) ) . ( $which === 'home' ? '1' : '2' )
	);
}
/** Siglas de la fase anterior: SF (semis), CF (cuartos), OF (octavos)… */
function sf_cup_prev_ko_short( $round ) {
	$order = sf_cup_stage( $round )['order'];
	$best  = null;
	foreach ( sf_cup_rounds_present( true ) as $r ) {
		$s = sf_cup_stage( $r );
		if ( $s['order'] < $order && ( $best === null || $s['order'] > $best['order'] ) ) { $best = $s; }
	}
	$m = array( 'semis' => 'SF', 'semis-po' => 'SF', 'cuartos' => 'CF', 'octavos' => 'OF', 'dieciseisavos' => 'DF', 'repechaje' => 'RP' );
	if ( ! $best ) { return 'SF'; }
	return isset( $m[ $best['key'] ] ) ? $m[ $best['key'] ] : 'G';
}
/** Primera fase de eliminación del torneo (para la leyenda de grupos). */
function sf_cup_first_ko_label() {
	$ko = sf_cup_rounds_present( true );
	if ( empty( $ko ) ) { return __( 'la siguiente fase', 'hub-santa-fe' ); }
	$s = sf_cup_stage( $ko[0] );
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s['short'] ) : strtolower( $s['short'] );
}

/* ------------------------------------------------------------
 * [copa_partido] — Partido destacado: en vivo, el próximo o el último.
 * Attrs: enlace="URL", logos="si", titulo="no", equipo, liga, temporada, demo.
 * ---------------------------------------------------------- */
function sf_cup_sc_partido( $atts ) {
	$a = sf_cup_atts( $atts, array( 'enlace' => '', 'logos' => '' ), 'copa_partido' );
	$pool = sf_cup_pool();
	if ( empty( $pool ) ) {
		return sf_cup_empty( $a, __( 'Partido destacado', 'hub-santa-fe' ), __( 'Todavía no hay partidos del torneo.', 'hub-santa-fe' ) );
	}

	$live = null; $next = null; $last = null;
	foreach ( $pool as $ev ) {
		if ( sf_cup_is_live( $ev ) ) {
			if ( $live === null || sf_ev_ts( $ev ) > sf_ev_ts( $live ) ) { $live = $ev; }
		} elseif ( ! sf_ev_finished( $ev ) ) {
			if ( sf_ev_ts( $ev ) >= time() && ( $next === null || sf_ev_ts( $ev ) < sf_ev_ts( $next ) ) ) { $next = $ev; }
		} else {
			if ( $last === null || sf_ev_ts( $ev ) > sf_ev_ts( $last ) ) { $last = $ev; }
		}
	}
	$ev = $live ? $live : ( $next ? $next : $last );
	if ( ! $ev ) {
		return sf_cup_empty( $a, __( 'Partido destacado', 'hub-santa-fe' ), __( 'Todavía no hay partidos del torneo.', 'hub-santa-fe' ) );
	}

	$logos = sf_cup_yes( $a['logos'] );
	$H = sf_cup_side( $ev, 'home' ); $A = sf_cup_side( $ev, 'away' );
	$hn = sf_cup_side_label( $H, $ev, 'home' ); $an = sf_cup_side_label( $A, $ev, 'away' );
	$es_live = sf_cup_is_live( $ev );
	$fin     = sf_ev_finished( $ev );

	// Estado (arriba a la derecha).
	if ( $es_live ) {
		$min = sf_cup_minute( $ev );
		$estado = '<span class="on">' . esc_html__( 'En vivo', 'hub-santa-fe' )
			. ( $min !== null ? ' · ' . esc_html( $min . "'" ) : ' · ' . esc_html__( 'Entretiempo', 'hub-santa-fe' ) ) . '</span>';
	} elseif ( $fin ) {
		$estado = '<span>' . esc_html__( 'Finalizado', 'hub-santa-fe' ) . '</span>';
	} else {
		$estado = '<span>' . esc_html( sf_cup_when( $ev ) ) . '</span>';
	}

	// Marcador o hora.
	if ( $es_live || $fin ) {
		$centro = '<span class="n">' . (int) $ev['intHomeScore'] . '<small>–</small>' . (int) $ev['intAwayScore'] . '</span>';
		$pens = sf_cup_pens( $ev );
		if ( $pens ) { $centro .= '<span class="vn">' . esc_html( sprintf( __( '%1$d–%2$d en penales', 'hub-santa-fe' ), $pens[0], $pens[1] ) ) . '</span>'; }
	} else {
		$ts = sf_ev_ts( $ev );
		$hora = ( $ts && (string) ( $ev['strTime'] ?? '' ) !== '00:00:00' ) ? wp_date( 'g:i a', $ts ) : __( 'Por definir', 'hub-santa-fe' );
		$centro = '<span class="hr">' . esc_html( $hora ) . '</span>';
	}
	$venue = trim( (string) ( $ev['strVenue'] ?? '' ) );
	if ( $venue !== '' ) { $centro .= '<span class="vn">' . esc_html( $venue ) . '</span>'; }

	// Pie: goleadores del partido y enlace al minuto a minuto.
	$goles = array();
	foreach ( sf_cup_goal_details( $ev ) as $g ) {
		$goles[] = $g['player'] . ( $g['minute'] !== '' ? " " . $g['minute'] . "'" : '' );
	}
	$enlace = trim( (string) $a['enlace'] );
	if ( $enlace === '' ) { $enlace = trim( (string) get_option( 'sf_cup_minuto_url', '' ) ); }
	$pie = '';
	if ( $goles || $enlace !== '' ) {
		$pie = '<div class="sfc-live-foot">'
			. ( $goles ? '<span class="gl">' . sf_cup_icon_ball() . esc_html( implode( ' · ', $goles ) ) . '</span>' : '<span></span>' )
			. ( $enlace !== '' ? '<a href="' . esc_url( $enlace ) . '">' . esc_html__( 'Minuto a minuto', 'hub-santa-fe' ) . ' &rarr;</a>' : '' )
			. '</div>';
	}

	$html = '<div class="' . esc_attr( $a['_class'] ) . '">'
		. sf_cup_head( $a, '' )
		. '<div class="sfc-card sfc-live">'
		. '<div class="sfc-live-head"><span>' . esc_html( sf_cup_ev_stage_label( $ev, false ) ) . '</span>' . $estado . '</div>'
		. '<div class="sfc-live-body">'
		. '<div class="side">' . sf_cup_crest( $H, 54, $logos ) . '<span class="nm">' . esc_html( $hn ) . '</span></div>'
		. '<div class="sfc-live-sc">' . $centro . '</div>'
		. '<div class="side">' . sf_cup_crest( $A, 54, $logos ) . '<span class="nm">' . esc_html( $an ) . '</span></div>'
		. '</div>' . $pie . '</div></div>';

	return sf_styles() . sf_cup_styles() . sf_demo_flag() . $html;
}
add_shortcode( 'copa_partido', 'sf_cup_sc_partido' );

function sf_cup_icon_ball() {
	return '<svg class="sfh-i" viewBox="0 0 24 24" width="13" height="13" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 8l3 2.2-1.1 3.5h-3.8L9 10.2z" fill="currentColor"/></svg>';
}

/* ------------------------------------------------------------
 * [copa_llave] — Llave de eliminación (cuartos → final).
 * Attrs: desde="cuartos", nota="…", titulo, equipo, liga, temporada, demo.
 * ---------------------------------------------------------- */
function sf_cup_sc_llave( $atts ) {
	$a = sf_cup_atts( $atts, array( 'desde' => 'cuartos', 'nota' => '' ), 'copa_llave' );

	$desde_round = sf_cup_round_of( $a['desde'] );
	$desde_order = $desde_round ? sf_cup_stage( $desde_round )['order'] : 0;

	$ko = sf_cup_rounds_present( true );
	$cols = array();
	foreach ( $ko as $r ) {
		$st = sf_cup_stage( $r );
		if ( $st['order'] < $desde_order ) { continue; }
		$cols[] = array( 'stage' => $st, 'ties' => sf_cup_ties( $r ) );
	}
	// Si el torneo todavía no llegó a la fase pedida, se muestran las que ya existen.
	if ( empty( $cols ) ) {
		foreach ( $ko as $r ) { $cols[] = array( 'stage' => sf_cup_stage( $r ), 'ties' => sf_cup_ties( $r ) ); }
	}
	if ( empty( $cols ) ) {
		return sf_cup_empty( $a, __( 'Llave de eliminación', 'hub-santa-fe' ), __( 'La fase de eliminación todavía no tiene partidos programados.', 'hub-santa-fe' ) );
	}

	$aux = '<span class="sfc-note">' . esc_html__( 'Global entre paréntesis', 'hub-santa-fe' ) . ' · <b>'
		. esc_html__( 'Negrilla', 'hub-santa-fe' ) . '</b> = ' . esc_html__( 'clasificado', 'hub-santa-fe' ) . '</span>';

	$html = '<div class="' . esc_attr( $a['_class'] ) . '">'
		. sf_cup_head( $a, __( 'Llave de eliminación', 'hub-santa-fe' ), '', $aux )
		. '<div class="sfc-brk" style="grid-template-columns:repeat(' . count( $cols ) . ',minmax(0,1fr))">';

	foreach ( $cols as $i => $col ) {
		$es_final = ( $col['stage']['key'] === 'final' || $col['stage']['key'] === 'final-po' );
		$html .= '<div class="sfc-brk-col" id="copa-' . esc_attr( $col['stage']['key'] ) . '">'
			. '<p class="cap">' . esc_html( $col['stage']['label'] ) . '</p>';
		if ( $es_final ) {
			$html .= sf_cup_final_card( $col['ties'], $col['stage'] );
		} else {
			foreach ( $col['ties'] as $tie ) { $html .= sf_cup_tie_card( $tie ); }
			if ( empty( $col['ties'] ) ) { $html .= '<div class="sfc-card sfc-empty">' . esc_html__( 'Por definir', 'hub-santa-fe' ) . '</div>'; }
		}
		$html .= '</div>';
	}
	$html .= '</div>';

	$nota = trim( (string) $a['nota'] );
	if ( $nota === '' ) { $nota = trim( (string) get_option( 'sf_cup_nota', '' ) ); }
	if ( $nota !== '' ) { $html .= '<p class="sfc-brk-foot">' . esc_html( $nota ) . '</p>'; }
	$html .= '</div>';

	return sf_styles() . sf_cup_styles() . sf_demo_flag() . $html;
}
add_shortcode( 'copa_llave', 'sf_cup_sc_llave' );

/** Tarjeta de una llave: cada equipo con el marcador de su partido de local. */
function sf_cup_tie_card( $tie ) {
	$rows = '';
	$doble = ( $tie['esperados'] > 1 && $tie['jugados'] > 1 );
	foreach ( $tie['sides'] as $i => $side ) {
		$leg = $tie['home_leg'][ $i ];
		if ( $leg && sf_ev_finished( $leg ) ) {
			$sc = '<span class="sc">' . (int) $leg['intHomeScore'] . '–' . (int) $leg['intAwayScore'] . '</span>';
		} elseif ( $leg && sf_cup_is_live( $leg ) ) {
			$sc = '<span class="sc">' . (int) $leg['intHomeScore'] . '–' . (int) $leg['intAwayScore'] . '</span>';
		} else {
			$sc = '<span class="sc pend">–</span>';
		}
		$ag = '';
		if ( $doble ) {
			$txt = (string) $tie['agg'][ $i ];
			if ( $tie['pens'] && $tie['winner'] === $i ) {
				$p = ( $i === 0 ) ? $tie['pens'] : array( $tie['pens'][1], $tie['pens'][0] );
				$txt .= ', ' . $p[0] . '–' . $p[1] . ' ' . __( 'pen.', 'hub-santa-fe' );
			}
			$ag = ' <span class="ag">(' . esc_html( $txt ) . ')</span>';
		}
		$rows .= '<div class="sfc-tie-row' . ( $tie['winner'] === $i ? ' win' : '' ) . '">'
			. sf_cup_dot( $side['name'] )
			. '<span class="nm">' . esc_html( sf_cup_name( $side['name'] ) ) . '</span>'
			. $sc . $ag . '</div>';
	}
	$nota = sf_cup_tie_note( $tie );
	return '<div class="sfc-tie">' . $rows . ( $nota !== '' ? '<div class="sfc-tie-note">' . esc_html( $nota ) . '</div>' : '' ) . '</div>';
}

/** Pie de la llave: «Ida en juego · Vuelta 17 sep, El Campín». */
function sf_cup_tie_note( $tie ) {
	$partes = array();
	if ( $tie['live'] ) {
		$partes[] = __( 'En juego', 'hub-santa-fe' );
	}
	if ( $tie['next'] ) {
		$ev = $tie['next'];
		$et = ( sf_cup_leg_index( $ev, array( $tie ) ) === 2 ) ? __( 'Vuelta', 'hub-santa-fe' ) : __( 'Ida', 'hub-santa-fe' );
		$txt = $et . ' ' . sf_cup_when( $ev, false );
		$v = trim( (string) ( $ev['strVenue'] ?? '' ) );
		if ( $v !== '' ) { $txt .= ', ' . $v; }
		$partes[] = $txt;
	}
	return implode( ' · ', $partes );
}

/** Tarjeta oscura de la gran final. */
function sf_cup_final_card( $ties, $stage ) {
	$tie = ! empty( $ties ) ? $ties[0] : null;
	$sides = array( array( 'name' => '', 'badge' => '', 'id' => 0, 'ph' => 'SF1' ), array( 'name' => '', 'badge' => '', 'id' => 0, 'ph' => 'SF2' ) );
	$labels = array( __( 'Por definir', 'hub-santa-fe' ), __( 'Por definir', 'hub-santa-fe' ) );
	$fechas = array(); $sede = '';

	if ( $tie ) {
		$pre = sf_cup_prev_ko_short( $stage['round'] );
		foreach ( $tie['sides'] as $i => $s ) {
			if ( trim( (string) $s['name'] ) !== '' ) {
				$sides[ $i ] = $s;
				$labels[ $i ] = sf_cup_name( $s['name'] );
			} else {
				$sides[ $i ]['ph'] = $pre . ( $i + 1 );
				$labels[ $i ] = sprintf( __( 'Ganador %s', 'hub-santa-fe' ), $pre . ( $i + 1 ) );
			}
		}
		foreach ( $tie['legs'] as $i => $ev ) {
			$et = ( count( $tie['legs'] ) > 1 ) ? ( $i === 0 ? __( 'Ida', 'hub-santa-fe' ) : __( 'Vuelta', 'hub-santa-fe' ) ) : __( 'Partido único', 'hub-santa-fe' );
			$marcador = sf_ev_finished( $ev ) ? ' (' . (int) $ev['intHomeScore'] . '–' . (int) $ev['intAwayScore'] . ')' : '';
			$fechas[] = $et . ' · ' . sf_cup_when( $ev, false ) . $marcador;
			if ( $sede === '' ) { $sede = trim( (string) ( $ev['strVenue'] ?? '' ) ); }
		}
	}
	if ( empty( $fechas ) ) { $fechas[] = __( 'Fechas por definir', 'hub-santa-fe' ); }
	if ( $sede === '' || $sede === 'Por definir' ) { $sede = __( 'Estadio por definir', 'hub-santa-fe' ); }

	$campeon = '';
	if ( $tie && $tie['winner'] !== null ) {
		$campeon = '<div class="when" style="margin-top:10px;color:var(--gold);font-weight:900;text-transform:uppercase;letter-spacing:.06em">'
			. esc_html( sprintf( __( 'Campeón: %s', 'hub-santa-fe' ), sf_cup_name( $tie['sides'][ $tie['winner'] ]['name'] ) ) ) . '</div>';
	}

	return '<div class="sfc-brk-final">'
		. '<div class="ttl">' . esc_html__( 'Gran final', 'hub-santa-fe' ) . '</div>'
		. '<div class="pair">'
		. '<span class="who">' . sf_cup_crest( $sides[0], 46 ) . esc_html( $labels[0] ) . '</span>'
		. '<span class="vs">VS</span>'
		. '<span class="who">' . sf_cup_crest( $sides[1], 46 ) . esc_html( $labels[1] ) . '</span>'
		. '</div>'
		. '<div class="when">' . esc_html( implode( ' · ', $fechas ) ) . '<br>' . esc_html( $sede ) . '</div>'
		. $campeon . '</div>';
}

/* ------------------------------------------------------------
 * [copa_resultados] — Resultados por fase, con pestañas.
 * Attrs: fases="3", limite="10", titulo, equipo, liga, temporada, demo.
 * ---------------------------------------------------------- */
function sf_cup_sc_resultados( $atts ) {
	$a = sf_cup_atts( $atts, array( 'fases' => 3, 'limite' => 10 ), 'copa_resultados' );

	$buckets = array();
	foreach ( sf_cup_pool() as $ev ) {
		if ( ! sf_ev_finished( $ev ) ) { continue; }
		$label = sf_cup_ev_stage_label( $ev, false );
		if ( ! isset( $buckets[ $label ] ) ) { $buckets[ $label ] = array( 'label' => $label, 'evs' => array(), 'ts' => 0 ); }
		$buckets[ $label ]['evs'][] = $ev;
		$buckets[ $label ]['ts'] = max( $buckets[ $label ]['ts'], sf_ev_ts( $ev ) );
	}
	if ( empty( $buckets ) ) {
		return sf_cup_empty( $a, __( 'Resultados', 'hub-santa-fe' ), __( 'Todavía no hay resultados del torneo.', 'hub-santa-fe' ) );
	}
	$buckets = array_values( $buckets );
	usort( $buckets, function( $x, $y ) { return $y['ts'] <=> $x['ts']; } );
	$buckets = array_slice( $buckets, 0, max( 1, (int) $a['fases'] ) );

	$uid   = 'sfcr' . wp_rand( 1000, 9999 );
	$tabs  = array(); $panes = '';
	$limite = max( 1, (int) $a['limite'] );
	foreach ( $buckets as $i => $b ) {
		$tabs[] = array( 'label' => $b['label'] );
		$evs = $b['evs'];
		usort( $evs, function( $x, $y ) { return sf_ev_ts( $x ) <=> sf_ev_ts( $y ); } );
		$rows = '';
		foreach ( array_slice( $evs, 0, $limite ) as $ev ) {
			$H = sf_cup_side( $ev, 'home' ); $A = sf_cup_side( $ev, 'away' );
			$live = sf_cup_is_live( $ev );
			$pens = sf_cup_pens( $ev );
			$rows .= '<div class="row">'
				. '<span class="d">' . esc_html( wp_date( 'D j M', sf_ev_ts( $ev ) ) ) . '</span>'
				. '<span class="h"><span class="t">' . esc_html( sf_cup_side_label( $H, $ev, 'home' ) ) . '</span>' . sf_cup_dot( $H['name'] ) . '</span>'
				. '<span class="sc' . ( $live ? ' live' : '' ) . '">' . (int) $ev['intHomeScore'] . ' - ' . (int) $ev['intAwayScore'] . '</span>'
				. '<span class="a">' . sf_cup_dot( $A['name'] ) . '<span class="t">' . esc_html( sf_cup_side_label( $A, $ev, 'away' ) ) . '</span></span>'
				. '<span class="v">' . esc_html( $pens ? sprintf( __( 'Penales %1$d–%2$d', 'hub-santa-fe' ), $pens[0], $pens[1] ) : (string) ( $ev['strVenue'] ?? '' ) ) . '</span>'
				. '</div>';
		}
		$panes .= '<div class="sfc-pan sfc-card sfc-res" data-i="' . (int) $i . '" id="' . esc_attr( $uid . '-' . $i ) . '" role="tabpanel"'
			. ( $i === 0 ? '' : ' hidden' ) . '>' . $rows . '</div>';
	}

	$html = '<div class="' . esc_attr( $a['_class'] ) . '" data-sfc-tabs>'
		. sf_cup_head( $a, __( 'Resultados', 'hub-santa-fe' ), '', sf_cup_tabs_html( $uid, $tabs ) )
		. $panes . '</div>';

	return sf_styles() . sf_cup_styles() . sf_demo_flag() . $html;
}
add_shortcode( 'copa_resultados', 'sf_cup_sc_resultados' );

/* ------------------------------------------------------------
 * [copa_proximos] — Próximos partidos del torneo.
 * Attrs: limite="4", tv="Win Sports+", titulo, equipo, liga, temporada, demo.
 * ---------------------------------------------------------- */
function sf_cup_sc_proximos( $atts ) {
	$a = sf_cup_atts( $atts, array( 'limite' => 4, 'tv' => '' ), 'copa_proximos' );

	$tv = trim( (string) $a['tv'] );
	if ( $tv === '' ) { $tv = (string) get_option( 'sf_tv', '' ); }

	$evs = array();
	foreach ( sf_cup_pool() as $ev ) {
		if ( sf_ev_finished( $ev ) ) { continue; }
		$ts = sf_ev_ts( $ev );
		if ( $ts && $ts < time() - 3 * HOUR_IN_SECONDS ) { continue; }
		$evs[] = $ev;
	}
	if ( empty( $evs ) ) {
		return sf_cup_empty( $a, __( 'Próximos partidos', 'hub-santa-fe' ), __( 'No hay partidos programados por ahora.', 'hub-santa-fe' ) );
	}
	usort( $evs, function( $x, $y ) { return sf_ev_ts( $x ) <=> sf_ev_ts( $y ); } );
	$evs = array_slice( $evs, 0, max( 1, (int) $a['limite'] ) );

	$items = '';
	foreach ( $evs as $ev ) {
		$ts = sf_ev_ts( $ev );
		$H = sf_cup_side( $ev, 'home' ); $A = sf_cup_side( $ev, 'away' );
		$por_definir = ( ! $ts || (string) ( $ev['strTime'] ?? '' ) === '00:00:00' );

		$sub = sf_cup_ev_stage_label( $ev, false );
		$v   = trim( (string) ( $ev['strVenue'] ?? '' ) );
		if ( $v !== '' ) { $sub .= ' · ' . $v; }

		$items .= '<div class="it">'
			. '<div class="cal"><span class="w">' . esc_html( $ts ? wp_date( 'D', $ts ) : '—' ) . '</span>'
			. '<span class="n">' . esc_html( $ts ? wp_date( 'j', $ts ) : '—' ) . '</span>'
			. '<span class="m">' . esc_html( $ts ? wp_date( 'M', $ts ) : '' ) . '</span></div>'
			. '<div><div class="mt">'
			. '<span class="tm">' . sf_cup_dot( $H['name'] ) . esc_html( sf_cup_side_label( $H, $ev, 'home' ) ) . '</span>'
			. '<span class="vs">vs</span>'
			. '<span class="tm">' . sf_cup_dot( $A['name'] ) . esc_html( sf_cup_side_label( $A, $ev, 'away' ) ) . '</span>'
			. '</div><div class="sub">' . esc_html( $sub ) . '</div></div>'
			. '<div class="rt"><span class="t">' . esc_html( $por_definir ? __( 'Por definir', 'hub-santa-fe' ) : wp_date( 'g:i a', $ts ) ) . '</span>'
			. ( ( $tv !== '' && ! $por_definir ) ? '<br><span class="tv">' . esc_html( $tv ) . '</span>' : '<br><span class="tv">—</span>' )
			. '</div></div>';
	}

	$html = '<div class="' . esc_attr( $a['_class'] ) . '">'
		. sf_cup_head( $a, __( 'Próximos partidos', 'hub-santa-fe' ) )
		. '<div class="sfc-nx">' . $items . '</div></div>';

	return sf_styles() . sf_cup_styles() . sf_demo_flag() . $html;
}
add_shortcode( 'copa_proximos', 'sf_cup_sc_proximos' );

/* ------------------------------------------------------------
 * [copa_goleadores] — Tabla de goleadores.
 * Attrs: limite="6", titulo, equipo, liga, temporada, demo.
 * ---------------------------------------------------------- */
function sf_cup_sc_goleadores( $atts ) {
	$a = sf_cup_atts( $atts, array( 'limite' => 6 ), 'copa_goleadores' );

	$rows = sf_cup_scorers();
	if ( empty( $rows ) ) {
		$msg = current_user_can( 'manage_options' )
			? __( 'La API no publica los goleadores de este torneo. Cárgalos en Ajustes → Hub Santa Fe → Goleadores de la copa.', 'hub-santa-fe' )
			: __( 'Todavía no hay goleadores para mostrar.', 'hub-santa-fe' );
		return sf_cup_empty( $a, __( 'Goleadores', 'hub-santa-fe' ), $msg );
	}
	$rows = array_slice( $rows, 0, max( 1, (int) $a['limite'] ) );

	$tr = ''; $pos = 0;
	foreach ( $rows as $r ) {
		$pos++;
		$tr .= '<tr>'
			. '<td class="rk">' . (int) $pos . '</td>'
			. '<td class="l"><span class="pl"><span class="av" style="background:' . esc_attr( sf_cup_color( $r['team'] ) ) . '">'
			. esc_html( sf_cup_initials( $r['player'] ) ) . '</span><span><span class="nm">' . esc_html( $r['player'] ) . '</span><br>'
			. '<span class="tm">' . esc_html( sf_cup_name( $r['team'] ) ) . '</span></span></span></td>'
			. '<td>' . esc_html( $r['pj'] === null ? '—' : (int) $r['pj'] ) . '</td>'
			. '<td>' . esc_html( $r['asis'] === null ? '—' : (int) $r['asis'] ) . '</td>'
			. '<td class="g">' . (int) $r['goles'] . '</td>'
			. '</tr>';
	}

	$html = '<div class="' . esc_attr( $a['_class'] ) . '">'
		. sf_cup_head( $a, __( 'Goleadores', 'hub-santa-fe' ) )
		. '<div class="sfc-card sfc-sco"><table class="sfc-tbl"><thead><tr>'
		. '<th>#</th><th class="l">' . esc_html__( 'Jugador', 'hub-santa-fe' ) . '</th>'
		. '<th>PJ</th><th>' . esc_html__( 'Asis', 'hub-santa-fe' ) . '</th><th>' . esc_html__( 'Goles', 'hub-santa-fe' ) . '</th>'
		. '</tr></thead><tbody>' . $tr . '</tbody></table></div></div>';

	return sf_styles() . sf_cup_styles() . sf_demo_flag() . $html;
}
add_shortcode( 'copa_goleadores', 'sf_cup_sc_goleadores' );

/* ------------------------------------------------------------
 * [copa_grupos] — Fase de grupos con pestañas por grupo.
 * Attrs: clasifican="2", grupos="A,B,C,D", titulo, equipo, liga, temporada, demo.
 * ---------------------------------------------------------- */
function sf_cup_sc_grupos( $atts ) {
	$a = sf_cup_atts( $atts, array( 'clasifican' => 2, 'grupos' => '' ), 'copa_grupos' );

	$data = sf_cup_groups();
	if ( empty( $data ) ) {
		return sf_cup_empty( $a, __( 'Fase de grupos', 'hub-santa-fe' ), __( 'Este torneo no tiene fase de grupos o todavía no hay partidos.', 'hub-santa-fe' ) );
	}

	// Pestañas: las del atributo (aunque no tengan datos) o las que existan.
	$claves = array_keys( $data );
	if ( trim( (string) $a['grupos'] ) !== '' ) {
		$claves = array();
		foreach ( explode( ',', (string) $a['grupos'] ) as $g ) {
			$g = strtoupper( trim( $g ) );
			if ( $g !== '' ) { $claves[] = $g; }
		}
	}

	// Torneo sin grupos identificados: una sola tabla, sin pestañas.
	$sin_grupos = ( count( $claves ) === 1 && $claves[0] === '—' );

	$cerrada = true;
	foreach ( $data as $g ) { if ( empty( $g['cerrado'] ) ) { $cerrada = false; } }

	$clasifican = max( 0, (int) $a['clasifican'] );
	$uid   = 'sfcg' . wp_rand( 1000, 9999 );
	$tabs  = array(); $panes = ''; $activo = 0;

	// Pestaña activa: el primer grupo que ya tenga partidos.
	foreach ( $claves as $i => $g ) {
		if ( isset( $data[ $g ] ) && ! empty( $data[ $g ]['rows'] ) ) { $activo = $i; break; }
	}

	foreach ( $claves as $i => $g ) {
		$tiene = isset( $data[ $g ] ) && ! empty( $data[ $g ]['rows'] );
		$tabs[] = array( 'label' => $g, 'disabled' => ! $tiene );

		$body = '';
		if ( $tiene ) {
			foreach ( $data[ $g ]['rows'] as $r ) {
				$cls = ( $clasifican > 0 && $r['pos'] <= $clasifican ) ? 'ok' : 'out';
				$frm = '';
				foreach ( $r['form'] as $f ) { $frm .= '<i class="' . esc_attr( $f ) . '"></i>'; }
				$dg  = (int) $r['dg'];
				$body .= '<tr class="' . $cls . '">'
					. '<td class="l pos">' . (int) $r['pos'] . '</td>'
					. '<td class="l"><span class="eq">' . sf_cup_dot( $r['name'] ) . '<span class="t">' . esc_html( sf_cup_name( $r['name'] ) ) . '</span></span></td>'
					. '<td>' . (int) $r['pj'] . '</td><td>' . (int) $r['g'] . '</td><td>' . (int) $r['e'] . '</td><td>' . (int) $r['p'] . '</td>'
					. '<td>' . (int) $r['gf'] . '</td><td>' . (int) $r['gc'] . '</td>'
					. '<td class="dg ' . ( $dg > 0 ? 'up' : ( $dg < 0 ? 'down' : '' ) ) . '">' . esc_html( ( $dg > 0 ? '+' : '' ) . $dg ) . '</td>'
					. '<td class="l"><span class="pts">' . (int) $r['pts'] . '</span><span class="frm">' . $frm . '</span></td>'
					. '</tr>';
			}
		}

		$tabla = $tiene
			? '<table class="sfc-tbl"><thead><tr>'
				. '<th class="l">' . esc_html__( 'Pos', 'hub-santa-fe' ) . '</th>'
				. '<th class="l">' . esc_html( $sin_grupos ? __( 'Equipo', 'hub-santa-fe' ) : sprintf( __( 'Equipo · Grupo %s', 'hub-santa-fe' ), $g ) ) . '</th>'
				. '<th>PJ</th><th>G</th><th>E</th><th>P</th><th>GF</th><th>GC</th><th>DG</th>'
				. '<th class="l">' . esc_html__( 'Pts · Últimos 5', 'hub-santa-fe' ) . '</th>'
				. '</tr></thead><tbody>' . $body . '</tbody></table>'
				. '<div class="sfc-lg"><span><i style="background:var(--win)"></i>'
				. esc_html( sprintf( __( 'Clasificado a %s', 'hub-santa-fe' ), sf_cup_first_ko_label() ) ) . '</span>'
				. '<span><i style="background:var(--loss)"></i>' . esc_html__( 'Eliminado', 'hub-santa-fe' ) . '</span></div>'
			: '<div class="sfc-empty">' . esc_html__( 'Sin partidos en este grupo todavía.', 'hub-santa-fe' ) . '</div>';

		$panes .= '<div class="sfc-pan sfc-card sfc-grp" data-i="' . (int) $i . '" id="' . esc_attr( $uid . '-' . $i ) . '" role="tabpanel"'
			. ( $i === $activo ? '' : ' hidden' ) . '>' . $tabla . '</div>';
	}

	$html = '<div class="' . esc_attr( $a['_class'] ) . '" id="copa-grupos" data-sfc-tabs>'
		. sf_cup_head( $a, __( 'Fase de grupos', 'hub-santa-fe' ),
			$cerrada ? __( 'Cerrada', 'hub-santa-fe' ) : __( 'En curso', 'hub-santa-fe' ),
			$sin_grupos ? '' : sf_cup_tabs_html( $uid, $tabs, $activo ) )
		. $panes . '</div>';

	return sf_styles() . sf_cup_styles() . sf_demo_flag() . $html;
}
add_shortcode( 'copa_grupos', 'sf_cup_sc_grupos' );

/* ------------------------------------------------------------
 * [copa_palmares] — Palmarés: más títulos + finales por año.
 * Attrs: limite="6", titulos="5", titulo, equipo, liga, temporada, demo.
 * ---------------------------------------------------------- */
function sf_cup_sc_palmares( $atts ) {
	$a = sf_cup_atts( $atts, array( 'limite' => 6, 'titulos' => 5 ), 'copa_palmares' );

	$rows = sf_cup_palmares();
	if ( empty( $rows ) ) {
		$msg = current_user_can( 'manage_options' )
			? __( 'Carga el palmarés en Ajustes → Hub Santa Fe → Palmarés de la copa (una línea por año).', 'hub-santa-fe' )
			: __( 'Todavía no hay palmarés para mostrar.', 'hub-santa-fe' );
		return sf_cup_empty( $a, __( 'Palmarés', 'hub-santa-fe' ), $msg );
	}

	$titulos = array_slice( sf_cup_titles( $rows ), 0, max( 1, (int) $a['titulos'] ) );
	$finales = array_slice( $rows, 0, max( 1, (int) $a['limite'] ) );

	$izq = '';
	foreach ( $titulos as $t ) {
		$izq .= '<div class="row">' . sf_cup_dot( $t['name'] ) . '<span>' . esc_html( sf_cup_name( $t['name'] ) ) . '</span>'
			. '<span class="n"><i class="cup"></i>' . (int) $t['n'] . '</span></div>';
	}

	$der = '';
	foreach ( $finales as $f ) {
		$der .= '<tr>'
			. '<td class="l yr">' . esc_html( $f['season'] ) . '</td>'
			. '<td class="l"><span class="eq" style="display:flex;align-items:center;gap:9px">' . sf_cup_dot( $f['champ'] )
			. '<span>' . esc_html( sf_cup_name( $f['champ'] ) ) . '</span></span></td>'
			. '<td class="l sub">' . esc_html( sf_cup_name( $f['runner'] ) ) . '</td>'
			. '<td class="l sub">' . esc_html( $f['score'] ) . '</td>'
			. '</tr>';
	}

	$html = '<div class="' . esc_attr( $a['_class'] ) . '">'
		. sf_cup_head( $a, __( 'Palmarés', 'hub-santa-fe' ) )
		. '<div class="sfc-pal">'
		. '<div class="sfc-card"><div class="ttl">' . esc_html__( 'Más títulos', 'hub-santa-fe' ) . '</div>' . $izq . '</div>'
		. '<div class="sfc-card"><table class="sfc-tbl"><thead><tr>'
		. '<th class="l">' . esc_html__( 'Año', 'hub-santa-fe' ) . '</th>'
		. '<th class="l">' . esc_html__( 'Campeón', 'hub-santa-fe' ) . '</th>'
		. '<th class="l">' . esc_html__( 'Subcampeón', 'hub-santa-fe' ) . '</th>'
		. '<th class="l">' . esc_html__( 'Final', 'hub-santa-fe' ) . '</th>'
		. '</tr></thead><tbody>' . $der . '</tbody></table></div>'
		. '</div></div>';

	return sf_styles() . sf_cup_styles() . sf_demo_flag() . $html;
}
add_shortcode( 'copa_palmares', 'sf_cup_sc_palmares' );

/* ------------------------------------------------------------
 * [copa_fases] — Chips de navegación por fase (anclas de la página).
 * Attrs: activa="semifinales", grupos="si", titulo, equipo, liga, temporada, demo.
 * ---------------------------------------------------------- */
function sf_cup_sc_fases( $atts ) {
	$a = sf_cup_atts( $atts, array( 'activa' => '', 'grupos' => 'si' ), 'copa_fases' );

	$chips = array();
	if ( ! sf_cup_no( $a['grupos'] ) ) {
		foreach ( sf_cup_pool() as $ev ) {
			if ( ! sf_cup_stage( $ev['intRound'] ?? 0 )['ko'] ) {
				$chips['grupos'] = __( 'Fase de grupos', 'hub-santa-fe' );
				break;
			}
		}
	}
	foreach ( sf_cup_rounds_present( true ) as $r ) {
		$st = sf_cup_stage( $r );
		$chips[ $st['key'] ] = $st['label'];
	}
	if ( empty( $chips ) ) { return ''; }

	$activa = sf_cup_norm( $a['activa'] );
	$out = '';
	foreach ( $chips as $key => $label ) {
		$on = ( $activa !== '' && ( $activa === $key || sf_cup_norm( $label ) === $activa ) );
		$out .= '<a class="' . ( $on ? 'on' : '' ) . '" href="#copa-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</a>';
	}

	return sf_styles() . sf_cup_styles() . '<div class="' . esc_attr( $a['_class'] ) . '">'
		. sf_cup_head( $a, '' ) . '<nav class="sfc-fases">' . $out . '</nav></div>';
}
add_shortcode( 'copa_fases', 'sf_cup_sc_fases' );

/* Alias con prefijo, por si otro plugin usa los nombres cortos. */
foreach ( array( 'partido', 'llave', 'resultados', 'proximos', 'goleadores', 'grupos', 'palmares', 'fases' ) as $sf_cup_sc ) {
	add_shortcode( 'santafe_copa_' . $sf_cup_sc, 'sf_cup_sc_' . $sf_cup_sc );
}
unset( $sf_cup_sc );
