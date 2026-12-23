# Metodología de trabajo

Este documento describe cómo se desarrolló el proyecto: qué hizo la persona, qué delegó en herramientas de IA y cómo verificó cada paso. Su objetivo es que cualquier decisión del código pueda rastrearse hasta su origen.

## Principio

La IA propone, la persona decide y responde por cada línea entregada. Ninguna salida de la IA entra al repositorio sin revisión humana y sin verificación independiente.

## Pipeline por módulo

El proyecto se dividió en módulos (M00 a M11). Cada uno siguió el mismo ciclo:

```mermaid
flowchart LR
    A[Investigación] --> B[Contexto]
    B --> C[Propuesta, spec y design]
    C --> D[Tasks atómicas]
    D --> E[Apply por subagente]
    E --> F[Verify con contexto fresco]
    F -->|hallazgos| E
    F -->|aprobado| G[PR por slice]
    H[Investigación nocturna] -.->|insumo| A
```

| Fase | Qué produce | Quién decide |
|---|---|---|
| Investigación | Hallazgos verificados contra el enunciado y el código | Persona (revisa) |
| Contexto | Guardarraíles, requisitos con su línea de origen, estado real del repo | Persona |
| Propuesta, spec y design | Alcance, requisitos verificables, decisiones con alternativas | Persona aprueba cada una |
| Tasks | Tareas de una sola acción, con dueño único por archivo | Persona aprueba el corte de PRs |
| Apply | Código y tests por slice, con un subagente por slice | Persona revisa antes del PR |
| Verify | Veredicto (aprobado, con advertencias o rechazado) | Persona lee el informe |

**Reglas del ciclo:**

- Cada tarea cita el requisito que cumple y la decisión que la respalda.
- Cada archivo tiene un solo dueño dentro de un módulo. Dos tareas nunca escriben el mismo archivo.
- El verify lo ejecuta un contexto nuevo, sin la conversación de la implementación. Así el revisor no hereda los supuestos del autor.
- Si el verify encuentra un problema, se corrige y se vuelve a verificar. No se avanza con hallazgos abiertos de severidad alta.

## Caso M09: pantallas de reportes

M09 es el caso de referencia del método. Se trabajó en cuatro momentos:

1. **Investigación.** Un subagente de solo lectura reconstruyó el estado del repo y detectó tres bloqueos: Livewire no estaba instalado, no había puente entre Alpine y el mapa, y la cuenta atrás no sobrevivía al re-render.
2. **Spec y design.** Se redactaron 14 requisitos, cada uno con su línea de origen en el enunciado. Las preguntas abiertas (Q1 a Q8) se cerraron una por una antes del design.
3. **Tasks.** Se generaron tareas atómicas y el corte en PRs. El pronóstico del slice P3 fue de unas 373 líneas, pero el conteo real fue de 489. Por eso el módulo se publicó en tres PRs (D172). Una tarea (T005) se movió de P1 a P3 después de que el análisis estático mostrara que no podía verificarse en P1 (D171).
4. **Apply y verify.** Ocho slices, cada uno con su rama, su verify y su PR hacia la rama tracker del módulo. Después de probar en el navegador se hicieron cambios de interfaz que el verify automático no había marcado (la vista previa del radio en Editar, D177).

**Qué se aprende de M09:** el pronóstico de tamaño se contrasta con el conteo real. Y la prueba en navegador encuentra cosas que los tests no encuentran.

## Caso M10: mapa público

- Se trabajó en modo automático: las fases y los slices se encadenaron sin pausa, y los PRs quedaron abiertos para que la persona los mergeara.
- El verify del slice P3 **rechazó** la home (hallazgo CRITICAL). La IA había escrito en voseo, y `AGENTS.md` del proyecto exige español neutro. Se corrigió y se volvió a verificar.
- Un verify detectó que la IA había reescrito un comentario útil solo para pasar un test textual (test gaming). Se restauró el comentario y se ajustó el test.
- La revisión manual en el navegador encontró un `TypeError` que los tests no cubrían: la capa de cortes no exponía sus límites. Se corrigió con un grupo de elementos que sí los expone.

**Qué se aprende de M10:** los tests pasan y el código puede estar mal. Un verify con contexto nuevo y una prueba manual cazan cosas distintas, y ninguna de las dos sobra.

## Caso M11: entrega y verificación final

- Se hicieron dos instalaciones desde un clon limpio, siguiendo solo el README.
- La primera instalación dejó en rojo la suite: el seeder crea 7 cortes y el test esperaba 3. El seeder no cambió; se corrigieron los tests y el README para reflejar los 7 cortes (D193).
- El README se escribió en español neutro, en contra de la recomendación inicial de la investigación (DM11-01). La decisión quedó registrada con su motivo (D192).

**Qué se aprende de M11:** una instalación limpia es la única prueba que demuestra que el README funciona. Y una recomendación de la investigación no es una decisión: hay que tomarla y registrarla.

## Cadena de investigación nocturna

Para investigar en paralelo sin frenar el trabajo de día se usó una cadena nocturna, con estas reglas:

- **Carril A:** subagentes de solo lectura que investigan en paralelo y devuelven informes.
- **Carril B:** un único orquestador en serie, el único que escribe los entregables en un sandbox.
- **Cola con timebox:** cada tarea tiene ID, entregable con ruta exacta, dependencias y tiempo máximo. Si no tiene entregable, no entra.
- **Nada entra al repo real sin revisión.** Los informes son insumos, no documentos finales.
- **Al despertar:** se lee primero el resumen, después los informes parciales o fallidos, y luego se vuelca lo útil a los documentos canónicos.

Las noches registraron también sus fallos (una tarea fallida y una parcial). Un fallo registrado vale más que un resultado sin contexto.

## Reglas de control

1. **Permiso antes de delegar.** Ningún subagente se lanza, y ninguna operación git de escritura se hace, sin aprobación explícita.
2. **No decidir en silencio.** Cada decisión se registra con sus alternativas, su motivo y su costo.
3. **Verify con contexto nuevo.** El revisor no conserva la conversación del autor.
4. **Prueba manual antes de entregar.** Un módulo no se cierra sin recorrerlo en el navegador.
5. **Commits convencionales y atómicos.** Un commit por unidad de trabajo revisable, sin atribución a herramientas.
6. **Cifras con fecha.** Cualquier número (tests, líneas, tiempos) se toma de una ejecución verificada, con su fecha.

## Estructura de la planificación

La planificación vive fuera del repositorio y no se publica. Su estructura es:

```
planificacion/
├── DECISIONES.md        decisiones técnicas con alternativas y motivo
├── MODULOS.md           mapa de módulos y su orden
├── modulos/MXX/         por módulo: investigación, propuesta, spec, design, tasks, pendientes
├── noche/               cadena nocturna: una carpeta por noche (cola, protocolo, informes)
├── defensa/             preparación de la revisión: notas por módulo y tarjetas de estudio
└── referencias/         investigaciones transversales (seguridad, optimización, estilo)
```

Las decisiones relevantes están resumidas en el propio repositorio, en `ARCHITECTURE.md` (ADR).

## Límites y deuda

- **Tiempos reales:** no se registraron de forma completa en todos los módulos. Donde falta el registro, el documento no inventa cifras.
- **Pruebas de JavaScript:** el proyecto no tiene un runner de pruebas para el código de la interfaz. El adaptador del mapa se cubre con pruebas de la vista y con una lista de verificación manual (D85).
- **Verificación de cifras:** las cifras de tests del documento deben coincidir con la última ejecución de la suite antes de la entrega.
- **Dependencia del criterio humano:** la IA produjo borradores que requirieron corrección en varios módulos. El método reduce ese riesgo, no lo elimina.
