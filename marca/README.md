# Sopa: kit de logo

**Concepto:** Cuenco. La flecha de descarga cae dentro de un tazón: la sopa donde llegan tus archivos.
**Paleta:** Verde pozole `#1F9E6E` · Amarillo elote `#F4C430` · Tinta `#0F2A22` · Papel `#F1F7F2` (fondo).
**Tipografía:** el texto "sopa" está construido con trazos geométricos propios (no depende de ninguna fuente ni licencia).

| Carpeta | Contenido |
|---|---|
| `1-maestros/` | SVG a color: símbolo, horizontal, apilado, versión negativa (para fondo oscuro) y corte para tamaños pequeños (`-small`, para 32 px o menos) |
| `2-una-tinta/` | Versiones en Tinta, en blanco y en verde, más el texto "sopa" solo |
| `3-web-y-app/` | favicon.ico/.svg, PNG 16/32/48, apple-touch-icon, icon-192/512, maskable, `site.webmanifest`, `head-snippet.html` y los SVG del ícono de app |
| `4-png/` | Todos los maestros en PNG con fondo transparente (1024 px los símbolos, 1600 px los logos con texto) |
| `5-presentacion/` | Hoja de marca: versiones, ícono, favicon, mockup del panel de descargas, paleta y reglas |

## Usarlo en la app PHP

Copia el contenido de `3-web-y-app/` (sin los SVG del ícono de app) a la raíz pública de la app y pega `head-snippet.html` dentro del `<head>`.

## Reglas

- **Área de protección:** alrededor del logo, un espacio igual al ancho del eje de la flecha (32 u en el lienzo de 256).
- **Tamaño mínimo:** logo horizontal 96 px de ancho; símbolo 24 px. Por debajo de 32 px usa `sopa-symbol-small` o el favicon.
- **Contraste:** el amarillo elote no se usa para texto sobre fondo claro. En fondos claros el texto va en Tinta; en oscuros, en blanco.
- **No:** intercambiar los colores del tazón y la flecha, rotar, agregar sombras o contornos, separar la flecha del tazón.

## Regenerar

```bash
python build.py   # maestros, versiones a una tinta, íconos y PNG (requiere cairosvg y pillow)
python hoja.py    # hoja de marca
```

Geometría (lienzo 256 u): tazón = semicírculo r 97 con borde en y 136; flecha con eje de 32 u (y 22–96) y punta a 45° hasta y 148;
separación entre flecha y tazón de 12 u. El corte pequeño usa eje de 44 u y separación de 20 u.

## Pendientes

- Buscar "Sopa" en el registro de marcas (IMPI) antes de registrarla.
