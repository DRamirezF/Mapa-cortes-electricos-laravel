# Metodología de trabajo

Este documento describe cómo se desarrolló el proyecto: qué hizo la persona, qué delegó en herramientas de IA, cómo verificó cada paso y qué módulos se trabajaron en paralelo o en serie. Su objetivo es que cualquier decisión del código pueda rastrearse hasta su origen.

## Principio

La IA propone y la persona decide. La persona responde por cada línea entregada. Ninguna salida de la IA entra al repositorio sin revisión humana y sin verificación independiente.

## Pipeline por módulo

Los módulos (M00 a M11) siguieron el mismo ciclo:

```mermaid
flowchart LR
    subgraph MXX[Módulo MXX]
        direction LR
        I[Investigación] --> K[Contexto]
        N[Investigación nocturna] --> K
        K --> P[Propuesta, spec y design]
        P --> T[Tasks atómicas]
        T --> A[Apply]
        A --> V[Verify con otro modelo]
        V -->|hallazgos| A
        V --> R[Revisión manual]
        R -->|hallazgo| A
        R -->|aprobada| L[PR listo]
    end
```

La investigación de día y la investigación nocturna corren en paralelo, y ambas alimentan el contexto del módulo.

| Fase | Qué produce |
|---|---|
| Investigación (diurna) | Hallazgos verificados contra el enunciado y el código |
| Investigación nocturna | Informes de la cadena nocturna, como insumo sin revisión previa |
| Contexto | Guardarraíles, requisitos con su línea de origen y estado real del repo |
| Propuesta, spec y design | Alcance, requisitos verificables y decisiones con alternativas |
| Tasks | Tareas de una sola acción, con dueño único por archivo y corte de PRs |
| Apply | Código y tests por slice |
| Verify | Veredicto: aprobado, aprobado con advertencias o rechazado |
| Revisión manual | Lectura y prueba en el navegador. Aprueba o devuelve hallazgos |
| PR listo | Slice que pasó verify y revisión manual |

**Reglas del ciclo:**

- Cada tarea cita el requisito que cumple y la decisión que la respalda.
- Cada archivo tiene un solo dueño dentro de un módulo. Dos tareas nunca escriben el mismo archivo.
- El verify lo ejecuta un modelo distinto al de apply, en un contexto nuevo. El revisor no hereda los supuestos del autor. En la práctica, el modelo de verify se cambiaba a mano en cada revisión.
- La revisión manual es la última puerta. Si aprueba, el PR queda listo. Si encuentra un hallazgo, vuelve a Apply.
- Los hallazgos de verify y de revisión manual se corrigen y se verifican de nuevo. No se avanza con hallazgos de severidad alta abiertos.

## Trabajo en paralelo y en serie

**Worktrees.** Cada módulo activo tuvo su propio árbol de trabajo (`git worktree`), con su rama y su carpeta. Así se pudo avanzar en dos módulos sin mezclar cambios. Como el stack de Docker es uno solo por equipo, se mantuvo un entorno encendido por vez (lo registró M08). Los worktrees se retiraron después del merge. Las copias sandbox de las noches ya no existen en disco.

**Dependencias.** El orden entre módulos sigue el grafo de `MODULOS.md`. M07 y M08 no dependen del dominio y pudieron avanzar en paralelo con M03 a M06.

```mermaid
flowchart LR
    M00 --> M01 --> M02 --> M03 --> M04
    M02 --> M07 --> M08
    M03 --> M05
    M03 --> M06
    M04 --> M09
    M05 --> M09
    M06 --> M10
    M08 --> M09
    M08 --> M10
    M09 --> M11
    M10 --> M11

    subgraph PAR[Solapamientos observados]
        direction TB
        P1[M05 ∥ M06 · 22 dic]
        P2[M02 ∥ M08 · 21 dic]
        P3[M09 ∥ M10 · 23 dic, unos 30 min]
        P4[M10 ∥ M11 Fase A · 23 dic]
    end
```

**En paralelo (con evidencia):**

- **M05 y M06 (22 dic):** se solaparon de 19:54 a 20:18. El `tasks.md` de M06 lo registra como previsto.
- **M02 y M08 (21 dic):** M08 se hizo dentro de la ventana de M02. El paquete de M08 lo registra.
- **M09 y M10 (23 dic):** unos 30 minutos, mientras M09 cerraba su rama tracker.
- **M10 y M11 (23 dic):** la Fase A de M11 (documentación) corrió con M10 en curso.
- **Noches:** la investigación corrió en paralelo (carril A, solo lectura) y la escritura en serie (carril B).

**En serie (por dependencia):** M00 → M01 → M02 → M03 → M04 → M09 → M11, y M03 → M05 y M06 → M10 → M11. Dentro de cada módulo, las fases van en serie, y los slices de apply también, porque cada rama depende del PR anterior.

**Excepción a registrar:** M07 se hizo primero en el sandbox de la noche 1 y después se llevó a su rama. No es paralelo a M01: su commit es anterior, y la dependencia en la rama real se cumplió al integrarlo.

## Casos por módulo

### M00 · Plan y arquitectura
- **Qué se hizo:** `ARCHITECTURE.md` como borrador, con los ADR mínimos y diagramas, integrado en `main` por el PR #1.
- **Decisión:** se corrigió "Pest" por "PHPUnit 12", porque PHP 8.3 no cumple los requisitos de Pest 5.
- **Verificación:** revisión contra la sección 7.2 del enunciado. No hay informe de verify del módulo.
- **Lección:** verificar la versión real de cada dependencia antes de fijarla en un ADR.

### M01 · Docker y entorno
- **Qué se hizo:** entorno de seis servicios con Dockerfile multietapa y `.env.example`, integrado por el PR #2.
- **Decisión:** se probó PHP 8.5, se descartó y se quedó en 8.4 (aprobado el 19 dic).
- **Verificación:** instalación limpia desde copia limpia, `composer check` y revisión independiente, que dio correcciones (APP_KEY vacía, base de test, healthcheck).
- **Lección:** la nota de defensa tiene que coincidir con lo que se ejecutó. En M01 hay dos notas que no coinciden sobre el arranque sin caché; antes de citarlo hay que resolverlo.

### M02 · Autenticación
- **Qué se hizo:** Fortify en modo headless, vistas Blade propias, validación en `CreateNewUser` y límite de intentos de inicio de sesión por IP.
- **Decisión:** un único PR a `main` con `size:exception` (D51, D66), con sub-ramas A y B (D64).
- **Verificación:** verify A encontró bytes nulos que truncaban datos, un 500 con UTF-8 inválido y `old()` mal usado. Se corrigieron con D70, D71 y `bail` en la Action. El verify B marcó un conflicto con D75 y JS sin decisión registrada.
- **Lección:** cada pasada de verify encontró fallos reales.

### M03 · Dominio de reportes
- **Qué se hizo:** modelo `Outage` con `geography`, enums, `OutageRules`, DTOs, Policy y cuatro Actions.
- **Decisión:** se publicó en un PR de unas 2.038 líneas con `size:exception`, frente a un pronóstico de unas 930 (D122). Se documentó el pronóstico fallido en lugar de reescribir commits.
- **Verificación:** tests con PostgreSQL real y un `EXPLAIN` sobre 100 000 filas. Los tests de dominio de la cola nocturna nunca se ejecutaron.
- **Lección:** el pronóstico de líneas falló sobre todo por los tests, no por el código de producción.

### M04 · Prevención de abusos
- **Qué se hizo:** dos límites por usuario (5 reportes por hora y 3 activos), dentro de la Action `CreateOutage` con `lockForUpdate`.
- **Decisión:** el límite vive en la Action y no en la ruta, porque Livewire no pasa por las rutas (D127 a D133).
- **Verificación:** revisión del PR #9 sin críticos y con dos advertencias. Prueba manual con dos procesos en paralelo: no se pasó del máximo de activos.
- **Lección:** enforzar la regla donde pasan todas las entradas, no donde pasa una.

### M05 · Expiración
- **Qué se hizo:** `due()`, `isDue()` y `effectiveStatus()` en el modelo, un job `ExpireOutages` y un scheduler cada minuto. Se entregó en tres PRs.
- **Decisión:** `active()` usa `>` y `due()` usa `<=` (D135). De dos a tres PRs por tamaño previsto (D139).
- **Verificación:** verify 1a y 1b con advertencias. Un fallo de base compartida se atribuyó a tests corriendo en paralelo, y desde entonces van en serie. Verify 2 aprobó la suite.
- **Lección:** la lectura define qué es "activo" y el job solo persiste. Los tests que comparten base van en serie.

### M06 · API pública del mapa
- **Qué se hizo:** `GET /api/v1/outages` con validación del bbox, consulta con `ST_DWithin`, Resource de lista blanca, tope de resultados, throttle y caché por celda.
- **Decisión:** el contrato OpenAPI se escribió antes del controlador (D140 a D144).
- **Verificación:** no hay informes de verify en la carpeta del módulo. La verificación consta en los tests y en la revisión posterior.
- **Corrección:** el redondeo de la celda de caché no contenía el bbox visible; se corrigió y se agregó un test (`4516019`).
- **Lección:** el contrato antes que la implementación. Un cambio que no lo respete se nota en la documentación.

### M07 · Sistema de diseño
- **Qué se hizo:** tokens en `@theme`, seis componentes Blade, layout con navbar y páginas de error.
- **Decisión:** se mantuvo el acento `#E5484D` aunque no cumple AA para texto normal, y se documentó como limitación (D35).
- **Verificación:** la verificación de la noche (12 tests, Pint y build) es el único registro con fecha. La revisión independiente y Lighthouse que menciona la defensa no tienen informe.
- **Lección:** cuando dos requisitos chocan, documentar el conflicto en lugar de cambiar el color en silencio.

### M08 · Adaptador del mapa
- **Qué se hizo:** Leaflet aislado en `outage-map.js` detrás de `<x-map>`, con una instancia por elemento, `destroy()` completo y polling que pausa con la pestaña oculta.
- **Decisión:** sin runner de pruebas de JavaScript, por presupuesto (D85). La cobertura queda en pruebas de vista y en una lista manual.
- **Corrección:** `Js::from` emitía una expresión que `JSON.parse` no leía, y el mapa no arrancaba. Se cambió a `json_encode` (D91).
- **Lección:** el formato de serialización se elige según lo que lee el cliente, no según la comodidad del helper.

### M09 · Pantallas de reportes
- **Qué se hizo:** tres pantallas Livewire (listado, crear, editar) con Form Objects, cuenta atrás y mapa que habla con el adaptador por eventos DOM.
- **Decisión:** la persona cuestionó el corte de PRs por el tope de 400 líneas. Se rehízo en siete slices más uno (D169) y se eligió `feature-branch-chain` (D170).
- **Verificación:** verify por slice, gate de tests, Pint, PHPStan y build, y checklist manual en navegador.
- **Corrección:** PHPStan no contaba los usos desde `tests/`, y T005 pasó de P1 a P3 (D171). El slice P3 midió 489 líneas frente a unas 373 previstas y se partió en tres PRs (D172).
- **Lección:** medir el tamaño real antes de publicar un PR.

### M10 · Mapa público
- **Qué se hizo:** home con mapa público, ruta `/mapa` y panel reutilizable con estados de carga, vacío, error y lista accesible.
- **Decisión:** la persona aprobó las recomendaciones M10-a a M10-m, y decidió que "Reintentar" ignore el backoff del 429 (F12).
- **Verificación:** siete verify, revisión manual en navegador y clon limpio de `main`.
- **Corrección:** el verify P3 rechazó la home por voseo (CRITICAL), en contra de la regla de español neutro. La revisión en navegador encontró un `TypeError` al pedir "Ver todos los cortes": la capa no exponía sus límites. Se corrigió con un grupo de elementos que sí los expone (`e0501a2`).
- **Lección:** los tests pueden pasar con un código roto. El navegador cazó lo que los tests no veían.

### M11 · Documentación y entrega
- **Qué se hizo:** README en español neutro, ARCHITECTURE final, OpenAPI y Retrospectiva.
- **Decisión:** el README en español neutro, contra la recomendación inicial (D192). El seeder se mantuvo con 7 cortes y se alinearon los tests (D193).
- **Verificación:** dos instalaciones limpias desde un clon público. La segunda sin imágenes ni contenedores previos.
- **Corrección:** en el clon de `main` la suite estaba en rojo, porque el test esperaba 3 cortes y el seeder crea 7. Se corrigió en el PR #45.
- **Lección:** un README y un test desalineados pasan desapercibidos hasta probar desde cero.

## Cadena de investigación nocturna

Para investigar sin frenar el trabajo de día se usó una cadena nocturna:

- **Carril A:** subagentes de solo lectura que investigan en paralelo y devuelven informes.
- **Carril B:** un único orquestador en serie, el único que escribe los entregables, en un sandbox.
- **Cola con timebox:** cada tarea tiene ID, entregable con ruta exacta, dependencias y tiempo máximo.
- **Nada entra al repo sin revisión.** Los informes son insumos, no documentos finales.
- **Al despertar:** primero el resumen, después los informes parciales o fallidos, y luego se vuelca lo útil a los documentos canónicos.

Las noches registraron sus fallos (una tarea fallida y una parcial). Un fallo registrado vale más que un resultado sin contexto.

## Reglas de control

1. **Permiso antes de delegar.** Ningún subagente se lanza, y ninguna operación git de escritura se hace, sin aprobación explícita.
2. **No decidir en silencio.** Cada decisión se registra con sus alternativas, su motivo y su costo.
3. **Verify con modelo y contexto distintos.** El revisor no es el modelo de apply y no conserva su conversación.
4. **Prueba manual antes de entregar.** Un módulo no se cierra sin recorrerlo en el navegador.
5. **Commits convencionales y atómicos.** Un commit por unidad de trabajo revisable, sin atribución a herramientas.
6. **Cifras con fecha.** Cualquier número (tests, líneas, tiempos) se toma de una ejecución verificada, con su fecha.

## Estructura de la planificación

La planificación vive fuera del repositorio y no se publica:

```
planificacion/
├── DECISIONES.md        decisiones técnicas con alternativas y motivo
├── MODULOS.md           mapa de módulos y su orden
├── modulos/MXX/         por módulo: investigación, propuesta, spec, design, tasks, pendientes
├── noche/               cadena nocturna: una carpeta por noche (cola, protocolo, informes)
├── defensa/             preparación de la revisión: notas por módulo y tarjetas de estudio
└── referencias/         investigaciones transversales (seguridad, optimización, estilo)
```

Las decisiones relevantes están resumidas en el repositorio, en `ARCHITECTURE.md` (ADR).

## Límites

- **Tiempos:** no hay registro completo por fase en todos los módulos. Donde falta, no se citan cifras.
- **Pruebas de JavaScript:** el proyecto no tiene runner de pruebas para la interfaz. El adaptador del mapa se cubre con pruebas de vista y una lista manual (D85).
- **Cifras de tests:** hay cifras distintas en distintos documentos. Se citan solo con su fecha de ejecución.
- **Revisión humana:** la IA se equivoca. El método reduce el riesgo, no lo elimina.
