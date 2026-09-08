=== Hub Santa Fe — Widgets (El Deportivo) ===
Requiere WordPress 5.8+ · PHP 7.4+ · Licencia GPLv2+ · Versión 2.2.0

Próximo partido, tabla Liga BetPlay y resultados recientes de cualquier equipo
colombiano, más la fase final de copa (llave de eliminación, resultados por
fase, próximos partidos, fase de grupos, goleadores y palmarés). Datos de
TheSportsDB (gratis, temporada actual, sin backend de pago).

== Instalación ==
1. Plugins → Añadir nuevo → Subir plugin → sube el .zip y activa.
2. Ajustes → Hub Santa Fe. Trae configurados:
   - API key: 123 (clave de prueba pública; consigue una propia para más estabilidad)
   - Equipo: 137621 (Independiente Santa Fe)
   - Liga: 4497 (Colombia Categoría Primera A / Liga BetPlay)
   - Copa: 5183 (Copa Colombia / Copa BetPlay)
3. Inserta los shortcodes.

== Shortcodes de equipo ==
[santafe_proximo]                  Próximo partido + contador. Attrs: equipo, previa="URL", ver="URL".
[santafe_tabla]                    Tabla Liga BetPlay. Attrs: equipo, limite, corte (def. 8).
[santafe_resultados limite="5"]    Últimos partidos + forma. Attrs: equipo, limite.

== Shortcodes de copa (fase final) ==
Todos aceptan: liga="5183", temporada="2026", titulo="…" (o titulo="no" para
ocultar la cabecera), equipo="…" (solo cambia el color de acento),
ancho="estrecho" y demo="si". Si se omite liga/temporada se usan los ajustes.

[copa_partido]      Partido destacado: el que está en vivo (con minuto), el próximo o el último.
                    Attrs: enlace="URL" (minuto a minuto), logos="si" (escudos reales en vez de iniciales).
[copa_llave]        Llave de eliminación con marcador de cada partido, global entre paréntesis,
                    penales y clasificado en negrilla. La última columna es la tarjeta de la gran final.
                    Attrs: desde="cuartos|octavos|semifinales|dieciseisavos", nota="…".
                    Si el torneo aún no llega a esa fase, muestra las fases que ya existen.
[copa_resultados]   Resultados con pestañas por fase («Cuartos · Ida», «Cuartos · Vuelta», «Octavos»…).
                    Attrs: fases="3" (cuántas pestañas), limite="10" (partidos por pestaña).
[copa_proximos]     Próximos partidos con fecha, hora, fase, estadio y canal.
                    Attrs: limite="4", tv="Win Sports+" (por defecto, el canal de los ajustes).
[copa_goleadores]   Tabla de goleadores (#, jugador, equipo, PJ, asistencias, goles). Attrs: limite="6".
[copa_grupos]       Fase de grupos con pestañas por grupo: PJ, G, E, P, GF, GC, DG, PTS y últimos 5.
                    Attrs: clasifican="2" (cuántos avanzan, barra verde), grupos="A,B,C,D,E,F,G,H".
[copa_palmares]     «Más títulos» + finales por año (año, campeón, subcampeón, marcador).
                    Attrs: limite="6" (finales), titulos="5".
[copa_fases]        Chips de navegación por fase; enlazan a #copa-grupos, #copa-octavos,
                    #copa-cuartos, #copa-semis y #copa-final. Attrs: activa="semifinales".

Cada shortcode existe también con el prefijo santafe_ ([santafe_copa_llave], etc.)
por si otro plugin ocupa los nombres cortos.

Ejemplo de página de copa:
  [copa_fases activa="semifinales"]
  [copa_partido enlace="https://…"]
  [copa_llave desde="cuartos"]
  [copa_resultados fases="3"]
  [copa_proximos limite="4"]
  [copa_goleadores limite="6"]
  [copa_grupos clasifican="2"]
  [copa_palmares]

== Equipos (atributo equipo="…") ==
Cada shortcode acepta equipo="…" para mostrar otro equipo con su color. Si se
omite, o si el valor no existe, se usa "santafe" (en los shortcodes de copa,
omitirlo deja el tema propio del torneo: azul noche con acento rojo).

  santafe      Independiente Santa Fe   rojo (por defecto)
  millonarios  Millonarios              azul
  nacional     Atlético Nacional        verde
  cali         Deportivo Cali           verde oscuro
  medellin     Independiente Medellín   rojo DIM
  junior       Junior de Barranquilla   rojo con acento azul
  america      América de Cali          rojo escarlata

Ejemplos:
  [santafe_tabla equipo="america" limite="10"]
  [santafe_proximo equipo="junior" previa="https://…"]

También se aceptan alias como "santa fe", "millos", "atlético nacional",
"deportivo cali", "dim", "atlético junior" o "américa de cali".
Para añadir equipos sin tocar el plugin, usa el filtro sf_teams.

== Cómo se arma la copa ==
- Rondas de TheSportsDB: 1..8 = fases/fechas de grupos, 32 = dieciseisavos,
  16 = octavos, 125 = cuartos, 150 = semifinales, 200 = final. El plugin
  consulta esas rondas (filtro sf_cup_rounds) y con ellas arma todo.
- Las llaves se agrupan por pareja de equipos: cada equipo muestra el marcador
  del partido que jugó de local y, entre paréntesis, el global. Los penales
  salen de intHomeScoreExtra/intAwayScoreExtra.
- Ida y vuelta se deducen por orden de fecha; si a una llave le falta un
  partido (aplazado), se deduce comparando con la fecha central de la ronda.
- Los partidos aplazados o cancelados se descartan, y el mismo partido
  publicado dos veces (a veces con local y visitante invertidos) se colapsa.
- Un cron horario (sf_cup_prime) refresca la caché en segundo plano para que
  las ~16 peticiones no las pague el primer visitante.
- Los partidos de hoy se releen con caché corta (ajuste «Refresco en vivo»)
  para el marcador en vivo; el minuto sale de strStatus o de la hora de inicio.

== Datos editoriales de la copa ==
TheSportsDB no publica goleadores del fútbol colombiano ni el historial de
campeones, así que esos dos bloques se cargan en Ajustes → Hub Santa Fe:

  Goleadores:  Jugador | Equipo | PJ | Asistencias | Goles      (una línea por jugador)
  Palmarés:    Año | Campeón | Subcampeón | Marcador            (una línea por final)
  Grupos:      A: Equipo 1, Equipo 2, …                         (solo si la API no marca el grupo)

Si la API llegara a traer los goles de cada partido, la tabla de goleadores se
calcula sola y la lista editorial se ignora. El campeón de la temporada en
curso se agrega solo al palmarés en cuanto la final queda definida.

== Modo demostración ==
El «Modo demostración» de los ajustes (o demo="si" en cualquier shortcode de
copa) muestra un torneo completo de ejemplo —grupos, octavos, cuartos, una
semifinal en vivo y la final por definir— para previsualizar el diseño sin
depender de la API. Mientras esté activo, los administradores ven un aviso.

== Endpoints usados (gratis) ==
- eventsround.php?id=4497&r=N&s=2026  -> tabla del torneo en curso, próximo y resultados
- eventsround.php?id=5183&r=N&s=2026  -> toda la copa (grupos y eliminación)
- eventsnextleague.php?id=4497        -> próximo partido (y detección de la fecha actual)
- eventspastleague.php?id=4497        -> resultados + forma
- lookuptable.php?l=4497              -> tabla oficial (respaldo, entre torneos)

== Internacional (Libertadores/Sudamericana) ==
Agrega sus IDs de TheSportsDB en «Ligas extra» (separados por coma) para que sus
partidos aparezcan en próximo y resultados. Los shortcodes de copa sirven para
cualquiera de esos torneos con liga="ID".

== Limitaciones de TheSportsDB ==
- No hay fichajes -> esa sección es editorial.
- No hay goleadores ni palmarés del fútbol colombiano -> se cargan a mano.
- Con la clave gratuita, eventsnextleague/eventspastleague/eventsseason vienen
  recortados (1 o 15 partidos) y lookuptable devuelve solo unas pocas filas. Por
  eso los widgets se apoyan en eventsround.php, que no viene recortado.
- lookuptable.php sigue devolviendo el torneo anterior durante semanas después de
  que arranca el nuevo semestre; solo se usa como respaldo (entre torneos).
- La clave 123 es compartida y puede ir lenta o responder «rate limit»; una
  clave propia mejora todo.

== Filtros para personalizar ==
sf_teams, sf_cup_rounds, sf_cup_stages, sf_cup_names, sf_cup_colors, sf_cup_abbr.

== Changelog ==
= 2.2.0 = Fase final de copa: [copa_partido], [copa_llave], [copa_resultados],
          [copa_proximos], [copa_goleadores], [copa_grupos], [copa_palmares] y
          [copa_fases], con datos de TheSportsDB (Copa BetPlay por defecto),
          marcador en vivo con caché corta, refresco por cron y modo demo con
          un torneo completo de ejemplo.
= 2.1.0 = La tabla se arma fecha a fecha (eventsround) y refleja el torneo en
          curso —Apertura/Finalización— con los 20 equipos, no la tabla oficial
          del semestre anterior. Próximo y resultados usan la misma fuente para
          esquivar el recorte de la clave gratuita. Leyenda «Torneo · Fecha N».
          Migración automática de los IDs de API-Football que dejaba la 1.x
          (liga 239 / equipo 1137), causa del mensaje «No hay partidos
          suficientes para construir la tabla todavía».
= 2.0.0 = Fuente cambiada a TheSportsDB (temporada actual gratis). Se quita fichajes.
= 1.x   = Versión con API-Football.
