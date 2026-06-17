=== Hub Santa Fe — Widgets (El Deportivo) ===
Requiere WordPress 5.8+ · PHP 7.4+ · Licencia GPLv2+ · Versión 2.0.0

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
[santafe_proximo]                  Próximo partido + contador. Attrs: previa="URL", ver="URL".
[santafe_tabla]                    Tabla Liga BetPlay. Attrs: limite, corte (def. 8).
[santafe_resultados limite="5"]    Últimos partidos + forma.

== Endpoints usados (gratis) ==
- eventsnextleague.php?id=4497   -> próximo partido
- eventspastleague.php?id=4497   -> resultados + forma
- lookuptable.php?l=4497         -> tabla

== Internacional (Libertadores/Sudamericana) ==
Agrega sus IDs de TheSportsDB en «Ligas extra» (separados por coma) para que sus
partidos aparezcan en próximo y resultados.

== Limitaciones de TheSportsDB ==
- No hay fichajes -> esa sección es editorial.
- La tabla por temporada está limitada a ligas «destacadas»; se usa la tabla
  vigente (sin temporada). Si no carga, registra una API key propia.
- La clave 123 es compartida y puede ir lenta; una clave propia mejora todo.

== Changelog ==
= 2.0.0 = Fuente cambiada a TheSportsDB (temporada actual gratis). Se quita fichajes.
= 1.x   = Versión con API-Football.
