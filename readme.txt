=== Hub Santa Fe — Widgets (El Deportivo) ===
Requiere WordPress 5.8+ · PHP 7.4+ · Licencia GPLv2+ · Versión 2.1.0

Próximo partido, tabla Liga BetPlay y resultados recientes de Independiente
Santa Fe. Datos de TheSportsDB (gratis, temporada actual, sin backend de pago).

== Instalación ==
1. Plugins → Añadir nuevo → Subir plugin → sube el .zip y activa.
2. Ajustes → Hub Santa Fe. Trae configurados:
   - API key: 123 (clave de prueba pública; consigue una propia para más estabilidad)
   - Equipo: 137621 (Independiente Santa Fe)
   - Liga: 4497 (Colombia Categoría Primera A / Liga BetPlay)
3. Inserta los shortcodes.

== Shortcodes ==
[santafe_proximo]                  Próximo partido + contador. Attrs: equipo, previa="URL", ver="URL".
[santafe_tabla]                    Tabla Liga BetPlay. Attrs: equipo, limite, corte (def. 8).
[santafe_resultados limite="5"]    Últimos partidos + forma. Attrs: equipo, limite.

== Equipos (atributo equipo="…") ==
Cada shortcode acepta equipo="…" para mostrar otro equipo con su color. Si se
omite, o si el valor no existe, se usa "santafe".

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

== Endpoints usados (gratis) ==
- eventsround.php?id=4497&r=N&s=2026  -> tabla del torneo en curso, próximo y resultados
- eventsnextleague.php?id=4497        -> próximo partido (y detección de la fecha actual)
- eventspastleague.php?id=4497        -> resultados + forma
- lookuptable.php?l=4497              -> tabla oficial (respaldo, entre torneos)

== Internacional (Libertadores/Sudamericana) ==
Agrega sus IDs de TheSportsDB en «Ligas extra» (separados por coma) para que sus
partidos aparezcan en próximo y resultados.

== Limitaciones de TheSportsDB ==
- No hay fichajes -> esa sección es editorial.
- Con la clave gratuita, eventsnextleague/eventspastleague/eventsseason vienen
  recortados (1 o 15 partidos) y lookuptable devuelve solo unas pocas filas. Por
  eso los widgets se apoyan en eventsround.php, que no viene recortado.
- lookuptable.php sigue devolviendo el torneo anterior durante semanas después de
  que arranca el nuevo semestre; solo se usa como respaldo (entre torneos).
- La clave 123 es compartida y puede ir lenta; una clave propia mejora todo.

== Changelog ==
= 2.1.0 = La tabla se arma fecha a fecha (eventsround) y refleja el torneo en
          curso —Apertura/Finalización— con los 20 equipos, no la tabla oficial
          del semestre anterior. Próximo y resultados usan la misma fuente para
          esquivar el recorte de la clave gratuita. Leyenda «Torneo · Fecha N».
          Migración automática de los IDs de API-Football que dejaba la 1.x
          (liga 239 / equipo 1137), causa del mensaje «No hay partidos
          suficientes para construir la tabla todavía».
= 2.0.0 = Fuente cambiada a TheSportsDB (temporada actual gratis). Se quita fichajes.
= 1.x   = Versión con API-Football.
