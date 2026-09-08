<?php
/**
 * Plugin Name:       Hub Santa Fe — Widgets (El Deportivo)
 * Description:        Próximo partido, tabla Liga BetPlay y resultados recientes de Independiente Santa Fe. Datos de TheSportsDB (gratis, temporada actual, con caché).
 * Version:           2.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            El Deportivo
 * License:           GPLv2 or later
 * Text Domain:       hub-santa-fe
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'SF_VERSION', '2.1.0' );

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
function sf_api_get( $path, $ttl_seconds, $use_cache = true ) {
	$ck = 'sf_' . md5( $path );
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
