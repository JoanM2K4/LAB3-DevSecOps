# T07 — Diagramas (draw.io, XML a mano)

Lee `docs/plan.md` §7 y §1. Puede ir en paralelo con T06.

## Frontera de archivos

```
docs/diagramas/arquitectura-antes.drawio
docs/diagramas/arquitectura-despues.drawio
docs/diagramas/trazas.drawio
```

## Qué construir

**Antes:** navegador → WordPress/WooCommerce (Laragon) → MySQL, con el
mu-plugin y la llamada a la API de DeepSeek. Sin pipeline, despliegue manual.

**Después:** repo → GitHub Actions (2 jobs) → imagen → kind → 2 pods → Service
NodePort → navegador, con el Secret de K8s alimentando `API_KEY`. Mostrar dónde
vive cada secreto por entorno.

**Trazas:** una petición de ejemplo desde el widget del chat hasta la base,
marcando los puntos donde OpenTelemetry instrumentaría (no implementado).

## Reglas

- **XML de draw.io escrito a mano**, con geometría, tamaños y estilos explícitos.
  Nada de Mermaid ni de generación automática.
- Una sola imagen por diagrama, sin nodos de hito.
- Etiquetas cortas en español, cajas alineadas a una grilla de 40 px.
- Nada de cajas que se solapen: el archivo debe abrirse limpio en draw.io.

## Prohibido

- Exportar PNG de trabajo (si acaso, un SVG al lado, nada más).
- Mermaid, `.mmd`, `.md` con el diagrama embebido.

## Al terminar

Verifica que el XML abre sin error de parseo:
`python -c "import xml.etree.ElementTree as E;E.parse('docs/diagramas/arquitectura-antes.drawio')"`
