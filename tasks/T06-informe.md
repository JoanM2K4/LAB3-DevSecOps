# T06 — Borrador del informe técnico

Lee `docs/plan.md` completo. Va al final, cuando existan las evidencias reales.

## Frontera de archivos

```
docs/informe.md          (borrador; Joan lo pasa a PDF)
```

## Estructura (6–10 páginas)

1. **Portada** — UTP, Tópicos Especiales 2, LAB-TE2-03, Joan Soto, 2-754-176,
   6GS141, facilitador Ing. Jorge A. Marín.
2. **Diagnóstico e inventario** (§1): tabla de componentes, tabla de secretos,
   ruta A y su justificación.
3. **Servicio y contenedor** (Pasos 2–3): contrato de la API, decisiones del
   Dockerfile **una por una con el riesgo que mitiga**, comparación Docker vs
   Podman en tabla (construcción, rootless, puertos, logs, carga en kind).
   Responder: por qué `hash_equals` y no `==`; qué riesgo tiene `/metrics`
   abierto y cómo se mitiga.
4. **Pipeline** (Paso 4): dos jobs, tabla control → qué detecta → hallazgo
   → corrección, y las 3 fallas provocadas.
5. **Secretos** (Paso 5): mapa por entorno, tabla de rotación, y la explicación
   de por qué borrar el archivo en un commit posterior no arregla nada.
6. **Cadena de suministro** (Paso 6, 8): conteo del SBOM, dependencias directas
   vs transitivas, el caso Trivy 2026 y qué cambió en el pipeline (SHA/digest).
7. **Políticas** (Paso 7): las reglas, la propia, y por qué una política
   versionada gana a un checklist.
8. **Kubernetes** (Pasos 9–12): despliegue, tabla de resiliencia (falla → qué
   hizo K8s → tiempo → peticiones fallidas), escalado con el reparto real,
   observabilidad y las 2 alertas.
9. **Análisis arquitectónico** (Paso 13): antes/después, 2 microservicios
   candidatos con API, datos y riesgos nuevos, 3 decisiones justificadas,
   3 riesgos pendientes.
10. **Conclusiones.**

## Reglas de redacción

- Lenguaje sencillo, sin adjetivos de marketing.
- Cada afirmación técnica con su evidencia (`Evidencia NN`).
- Lo que no se hizo, se dice: "no implementado", "propuesta", "no verificado".
  Inventar una prueba es motivo de cero.
- Nada de datos personales reales.

## Prohibido

- Rellenar con texto genérico de blog.
- Afirmar compatibilidad total Docker/Podman.
- Presentar el laboratorio como migración completa del sistema.
