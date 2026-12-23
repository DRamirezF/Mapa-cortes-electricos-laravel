# PLAN.md: Mapa de Cortes Eléctricos (monolito Laravel)

> Plan escrito el viernes 18 de diciembre de 2026, antes de cualquier código de la aplicación.
> Este documento no se reescribe. Al final agregaré la sección «Retrospectiva», para comparar lo estimado con lo real.

## 1. Plazos y disponibilidad

| Hito | Fecha |
|---|---|
| Prueba recibida | miércoles 16 dic 2026, 17:27 |
| Plan escrito | viernes 18 dic 2026 |
| Meta propia de entrega | martes 22 dic 2026, fin del día |
| Último push permitido por este plan | miércoles 23 dic 2026, 14:00 |
| Límite de entrega | miércoles 23 dic 2026, 17:27 |

Disponibilidad: dedicación completa. Sábado desde la mañana (unas 8 horas) y de domingo a martes unas 10 horas por día. El miércoles por la mañana (unas 4 horas) es la reserva.

## 2. Supuestos de la estimación

- La estimación total (33 horas) supera el rango del enunciado (16 a 24 horas) porque incluye la revisión del código de cada módulo antes de integrarlo y dos verificaciones de instalación limpia.
- Todo el entorno (PHP, Composer, Node y los tests) corre en Docker.
- Las estimaciones son de trabajo efectivo y no incluyen pausas.
- Cada estimación lleva una confianza (alta, media o baja).

## 3. Forma de trabajo

- El primer commit va directo a `main` y contiene solo `PLAN.md`, `.gitignore` y `.gitattributes` (`eol=lf`). Se sube a GitHub en el momento.
- Después, cada módulo se trabaja en una rama propia y se integra con un pull request.
- Commits pequeños con el formato de commits convencionales.
- Cada módulo incluye sus tests. No hay una fase de tests al final.
- Un módulo está terminado cuando:
  - Sus tests pasan,
  - Pint y Larastan no reportan errores,
  - Sus ADR en `ARCHITECTURE.md` están actualizados,
  - Y el código fue revisado.
- **Medición del tiempo real:** la descripción de cada pull request registra la hora de inicio y de fin de cada tarea. La Retrospectiva usa esos datos.

## 4. Hitos

| Hito | Criterio de cumplimiento | Fecha prevista |
|---|---|---|
| H1. Plan | `PLAN.md` está en el primer commit y en GitHub | sábado 19, madrugada |
| H2. Entorno | Un clon nuevo del repositorio arranca con `docker compose up -d` | sábado 19, noche |
| H3. Base visual y autenticación | Registro, inicio y cierre de sesión con el diseño final | domingo 20 |
| H4. Backend completo | Dominio, límites, expiración y API pública, con tests | lunes 21 |
| H5. Interfaz completa | Crear, editar, cerrar y listar reportes; mapa público en la portada y en su página | martes 22 |
| H6. Entrega | Instalación limpia verificada, Retrospectiva escrita, repositorio público y correo de entrega enviado | martes 22 |

## 5. Tareas en orden de ejecución

Los módulos conservan su número. M07 se ejecuta antes que M02 para que las pantallas de autenticación se construyan una sola vez, con el diseño final.

### M00. Plan y arquitectura — 2,25 h · confianza alta

| # | Tarea | Estimación |
|---|---|---|
| 0.1 | Escribir `PLAN.md`; primer commit y push a GitHub | 0,5 h |
| 0.2 | Listar las ambigüedades del enunciado. Decidir cuáles se consultan por correo; el resto va a «Suposiciones» | 0,25 h |
| 0.3 | Borrador de `ARCHITECTURE.md`: diagrama de servicios, diagrama de capas, modelo de datos, superficie HTTP y ADR iniciales | 1,5 h |

### M01. Docker y entorno — 4,25 h · confianza baja

| # | Tarea | Estimación |
|---|---|---|
| 1.1 | Instalar Docker Desktop con WSL2 y comprobar que funciona | 0,5 h |
| 1.2 | Crear la aplicación Laravel 13 con `composer create-project` dentro de un contenedor, en una carpeta temporal, y moverla al repositorio | 0,25 h |
| 1.3 | Dockerfile de varias etapas: Composer, Node (compila los recursos con Vite) y PHP-FPM final, sin Node y sin `root`, con permisos en `storage` y `bootstrap/cache`. Nginx copia `public/` desde la etapa de compilación | 1 h |
| 1.4 | `docker-compose.yml`: app, Nginx, PostgreSQL con PostGIS, Redis, worker de colas y scheduler. Comprobaciones de estado, `depends_on` con `service_healthy` y volúmenes | 0,75 h |
| 1.5 | Entorno de desarrollo: archivo de Compose aparte con el código montado como volumen. Etapa con dependencias de desarrollo para correr los tests | 0,5 h |
| 1.6 | `.env.example` completo; `APP_KEY` generada una sola vez y compartida por app, worker y scheduler; comando único de migraciones y seeders | 0,5 h |
| 1.7 | Hook de git que exige Pint; Larastan en nivel bajo | 0,25 h |
| 1.8 | Prueba temprana de instalación limpia: clonar en otra carpeta y arrancar | 0,25 h |
| 1.9 | Revisión del código | 0,25 h |

### M07. Sistema de diseño — 2,5 h · confianza media

| # | Tarea | Estimación |
|---|---|---|
| 7.1 | Tokens en Tailwind v4 (`@theme`) con los nombres exactos del enunciado, tipografías y fondo con cuadrícula | 0,5 h |
| 7.2 | Componentes Blade: tarjeta, panel de ventana, paso, etiqueta, botón y campo con error en línea | 0,75 h |
| 7.3 | Layout, barra de navegación y páginas de error 403, 404, 419, 429 y 500 | 0,75 h |
| 7.4 | Componente `<x-time>`: el servidor imprime UTC y el navegador lo muestra en la zona del usuario con `Intl` | 0,25 h |
| 7.5 | Revisión del código | 0,25 h |

### M02. Autenticación — 2 h · confianza alta

| # | Tarea | Estimación |
|---|---|---|
| 2.1 | Fortify sin vistas propias; sesiones en Redis, regeneración de sesión y cookies seguras | 0,5 h |
| 2.2 | Pantallas de inicio de sesión y registro con los componentes de M07 | 0,5 h |
| 2.3 | Límites de solicitudes en el inicio de sesión **y** en el registro | 0,25 h |
| 2.4 | Tests: registro, inicio y cierre de sesión, acceso de invitados y usuarios, límites de autenticación | 0,5 h |
| 2.5 | Revisión del código | 0,25 h |

### M03. Dominio de reportes — 3,5 h · confianza media

| # | Tarea | Estimación |
|---|---|---|
| 3.1 | Migración: ULID, `geography(Point)`, índice GiST, índice sobre estado y vencimiento, marcas de tiempo en UTC | 0,5 h |
| 3.2 | Modelo, enums de estado y de tipo de duración, casts, relaciones, protección de asignación masiva y scope de activos | 0,5 h |
| 3.3 | Clase única de reglas de validación, con los límites tomados de la configuración | 0,25 h |
| 3.4 | Actions para crear, editar (techo de 72 horas y vencimiento futuro) y cerrar. Cada una vuelve a comprobar que el reporte siga activo | 1 h |
| 3.5 | Policy de reportes | 0,25 h |
| 3.6 | Factory y seeder: usuario de demostración y cortes de ejemplo | 0,25 h |
| 3.7 | Tests: autorización entre usuarios, reporte que vence durante la edición, límites de la edición | 0,5 h |
| 3.8 | Revisión del código | 0,25 h |

### M04. Prevención de abusos — 1,75 h · confianza media

| # | Tarea | Estimación |
|---|---|---|
| 4.1 | Límite de reportes nuevos por hora y por usuario dentro de la Action de creación, configurable por variables de entorno | 0,5 h |
| 4.2 | Máximo de reportes activos por usuario, con bloqueo de fila dentro de una transacción | 0,5 h |
| 4.3 | Excepciones de dominio y tests de ambos límites | 0,5 h |
| 4.4 | Revisión del código | 0,25 h |

### M05. Expiración — 1,75 h · confianza alta

| # | Tarea | Estimación |
|---|---|---|
| 5.1 | `expires_at` siempre definido; el scope de activos se usa en todas las lecturas | 0,5 h |
| 5.2 | Tarea programada cada minuto que encola un job; el job llama a la Action de expiración | 0,5 h |
| 5.3 | Tests: duración fija, «hasta que se cierre», tope de 72 horas y scheduler atrasado | 0,5 h |
| 5.4 | Revisión del código | 0,25 h |

### M06. API del mapa público — 2,25 h · confianza media

| # | Tarea | Estimación |
|---|---|---|
| 6.1 | `GET /api/v1/outages` con filtro por área visible: busca círculos que intersectan la ventana, no solo centros dentro de ella. Límite holgado por IP | 0,75 h |
| 6.2 | API Resource con campos explícitos y sin datos personales; formato de error JSON uniforme | 0,5 h |
| 6.3 | `docs/openapi.yaml` | 0,25 h |
| 6.4 | Tests: área visible, círculo que entra sin su centro, orden lat/lng, ausencia de datos personales, errores de validación | 0,5 h |
| 6.5 | Revisión del código | 0,25 h |

### M08. Adaptador del mapa — 2,75 h · confianza baja

| # | Tarea | Estimación |
|---|---|---|
| 8.1 | Componente Blade `<x-map>` con la configuración inyectada desde `config()` en tiempo de ejecución | 0,5 h |
| 8.2 | Adaptador JavaScript sobre Leaflet: crear, destruir, círculos en metros, marcador arrastrable, eventos, íconos empaquetados con Vite y atribución de OpenStreetMap | 1,25 h |
| 8.3 | Estabilidad ante re-renderizados de Livewire (`wire:ignore`, inicialización idempotente) y documentación de la comunicación con Livewire | 0,75 h |
| 8.4 | Revisión del código | 0,25 h |

### M09. Pantallas de reportes — 5 h · confianza baja

| # | Tarea | Estimación |
|---|---|---|
| 9.1 | Crear reporte: punto por clic o arrastre; vista previa del radio en Alpine, sin servidor; duración; aviso de cortes cercanos | 1,25 h |
| 9.2 | «Mis reportes»: paginación, estado y tiempo restante | 0,75 h |
| 9.3 | Editar: radio, descripción y contador de duración con techo y piso | 1,25 h |
| 9.4 | Cerrar («La electricidad ha vuelto») | 0,25 h |
| 9.5 | Estados de carga, vacío y error; mensajes de validación junto a cada campo | 0,25 h |
| 9.6 | Tests con `Livewire::test()`: datos válidos e inválidos, manipulación del estado del componente, límites mostrados en la interfaz | 0,75 h |
| 9.7 | Revisión del código | 0,5 h |

### M10. Mapa público — 2,25 h · confianza media

| # | Tarea | Estimación |
|---|---|---|
| 10.1 | Portada: sección principal, «cómo funciona» y mapa | 0,75 h |
| 10.2 | Página del mapa: consulta periódica, pausa con la pestaña oculta, recarga al mover o hacer zoom, detalle con la descripción insertada como texto | 1 h |
| 10.3 | Diseño adaptable a móviles, contraste y prueba de que el HTML no contiene datos personales | 0,25 h |
| 10.4 | Revisión del código | 0,25 h |

### M11. Documentación y entrega — 2,75 h · confianza media

| # | Tarea | Estimación |
|---|---|---|
| 11.1 | `ARCHITECTURE.md` final: ADR, seguridad, escalabilidad y tabla de rutas | 0,75 h |
| 11.2 | `README.md` completo, con «Suposiciones», funcionalidades opcionales y «Limitaciones conocidas» | 0,75 h |
| 11.3 | Instalación limpia final: clonar en una carpeta nueva y seguir el README desde cero | 0,5 h |
| 11.4 | Retrospectiva | 0,5 h |
| 11.5 | Repositorio público verificado desde una ventana de incógnito; responder el correo con la URL | 0,25 h |

## 6. Calendario

| Día | Módulos | Horas |
|---|---|---|
| Sábado 19, madrugada | M00 (0.1) | 0,5 |
| Sábado 19, tarde y noche | M00 (resto), M01 | 6 |
| Domingo 20 | M07, M02, M03 | 8 |
| Lunes 21 | M04, M05, M06, M08, M09 (9.1) | 9,75 |
| Martes 22 | M09 (resto), M10, M11 | 8,75 |
| Miércoles 23 (hasta las 14:00) | Reserva | ~4 |
| **Total estimado** | | **33** |

## 7. Puntos de control

Al final de cada día se compara lo planeado con lo hecho:

- **Atraso menor a 2 horas:** se recupera al día siguiente.
- **Atraso de 2 horas o más:** se aplica el siguiente recorte de la sección 9.
- **El miércoles a las 14:00** se hace el último push, esté como esté.

## 8. Cobertura de los tests exigidas (5.1.12)

| Prueba exigida | Módulo |
|---|---|
| Autenticación: registro, inicio y cierre de sesión, acceso de invitados y usuarios | M02 |
| Creación de reportes con datos válidos e inválidos, a nivel de componente Livewire | M09 |
| Un usuario no puede editar ni cerrar reportes ajenos, aunque manipule el estado o el payload | M03 (Policy y Actions), M09 (componentes) |
| Límites de solicitudes y de reportes activos | M04 (y M02 para autenticación) |
| Expiración por duración fija y «hasta que se cierre», con el tope de 72 horas | M05 |
| El mapa público no filtra datos personales | M06 (JSON), M10 (HTML y estado de Livewire) |

## 9. Recortes si hay atraso (en este orden)

Nunca se recorta un requisito obligatorio del enunciado.

1. Las funcionalidades opcionales no se empiezan.
2. `wire:navigate` no se usa.
3. El aviso de cortes cercanos se elimina. El ADR de duplicados queda como «permitir superposición».
4. Larastan se quita del flujo; Pint se mantiene.
5. El contador de duración se simplifica (menos botones). Las reglas del servidor no cambian.
6. La pausa de la consulta periódica con la pestaña oculta se elimina.

## 10. Funcionalidades opcionales

Solo si todo lo obligatorio está terminado y la reserva del miércoles sigue intacta. En este orden: B7 (integración continua con GitHub Actions), B9 (historial y estadísticas), B2 (confirmación de la comunidad) y B4 (pruebas de navegador).

## 11. Riesgos y mitigación

Probabilidad e impacto: A = alto, M = medio, B = bajo.

| # | Riesgo | Prob. | Impacto | Mitigación |
|---|---|---|---|---|
| R1 | Un commit de código aparece antes que `PLAN.md` | B | A (descalifica) | El primer commit solo tiene `PLAN.md`, `.gitignore` y `.gitattributes`, y se sube a GitHub antes de crear la aplicación |
| R2 | El sistema no arranca siguiendo el README | M | A (descalifica) | Instalación limpia al terminar M01 y otra vez en M11 |
| R3 | Un secreto o el `.env` termina en el repositorio | B | A (descalifica) | `.gitignore` desde el primer commit; revisar `git status` antes de cada commit |
| R4 | Push después del límite o repositorio privado | B | A (descalifica) | Último push el miércoles a las 14:00; verificación desde una ventana de incógnito |
| R5 | Finales de línea CRLF rompen los scripts dentro de Linux | M | A | `.gitattributes` con `eol=lf` desde el primer commit |
| R6 | `APP_KEY` vacía o distinta en cada contenedor | M | A | Se genera una vez y la comparten app, worker y scheduler |
| R7 | La carpeta del repositorio ya no está vacía cuando se crea la aplicación | A | M | `composer create-project` en un contenedor, en una carpeta temporal, y mover el resultado al repositorio |
| R8 | Montar el código desde el disco de Windows es lento | M | M | Medirlo en M01; si es lento, mover el repositorio al sistema de archivos de WSL2 |
| R9 | Permisos de `storage` y `bootstrap/cache` al ejecutar sin `root` | M | M | Asignar propietario en el Dockerfile; probar desde la primera imagen |
| R10 | `depends_on` sin comprobación de estado no espera a la base de datos | M | M | `healthcheck` y `condition: service_healthy` |
| R11 | Nginx sirve recursos viejos desde un volumen compartido | M | M | Nginx copia `public/` desde la etapa de compilación |
| R12 | Cambios de API en Laravel 13, Livewire 4 o Tailwind 4 | M | M | Consultar la documentación oficial actual antes de usar cada API |
| R13 | El registro no tiene límite de solicitudes por defecto en Fortify | A | M | Límite explícito y prueba específica |
| R14 | Las acciones de Livewire no pasan por el middleware de la ruta | A | A | Límites dentro de la Action; autorización con la Policy dentro de cada acción; identificadores con `#[Locked]` |
| R15 | Datos personales en el JSON, el HTML o el estado de Livewire | M | A | API Resource con campos explícitos; el mapa público no pasa datos por Livewire; pruebas que buscan nombre, correo e identificador |
| R16 | XSS por la descripción en el detalle del mapa | M | A | Insertar la descripción como texto, nunca como HTML |
| R17 | Dos envíos simultáneos superan el máximo de reportes activos | B | M | Bloqueo de fila dentro de una transacción |
| R18 | El scheduler se atrasa y aparecen reportes vencidos | M | A | La lectura filtra por `expires_at`; el scheduler solo actualiza el estado guardado |
| R19 | Se filtra por el centro y desaparecen círculos que sí se ven | M | M | La consulta busca círculos que intersectan la ventana; prueba específica |
| R20 | Orden lat/lng invertido o mezcla de kilómetros y metros | A | M | Una sola conversión en el adaptador y otra en el backend, con pruebas |
| R21 | `wire:model.live` en el radio rompe la vista previa sin servidor | M | M | El radio vive en Alpine y se envía a Livewire al guardar |
| R22 | El mapa se duplica o pierde estado cuando Livewire re-renderiza | A | M | `wire:ignore`, inicialización idempotente y `destroy()`; prueba manual en cada pantalla con mapa |
| R23 | Los íconos de marcador de Leaflet no cargan con Vite | A | B | Importar los íconos como recursos de Vite dentro del adaptador |
| R24 | PostGIS no existe en SQLite | A | M | Las pruebas corren contra PostgreSQL con PostGIS en Docker |
| R25 | Política de uso de las teselas de OpenStreetMap | B | B | Atribución visible; proveedor intercambiable desde el adaptador; documentado en `ARCHITECTURE.md` |
| R26 | Cambio en vivo durante la revisión | M | M | Cada valor de negocio vive en un solo lugar (configuración y clase de reglas) |
| R27 | El martes concentra demasiado trabajo | A | M | Puntos de control diarios, recortes en orden y reserva del miércoles |

## Retrospectiva

Se completa al final del proyecto.

> Escrita el 23 de diciembre de 2026, al cerrar la entrega. La línea anterior es parte del
> plan original congelado: se conserva y la Retrospectiva se agrega debajo, sin tocar las
> estimaciones ni el calendario de arriba. Donde un dato no quedó registrado se dice, no se
> inventa.

### 1. Resumen

Se entregaron los 12 módulos planificados en un repositorio público de GitHub, dentro del
plazo (miércoles 23, 17:27): app Laravel única con Docker, mapa público, reportes
autenticados (crear, editar, cerrar, listar), API JSON documentada, expiración, límites de
abuso, autenticación y sistema de diseño. El plan estimaba 33 horas. Las horas reales no se
registraron de forma sistemática (§4); lo que sí consta es el historial de merges (§5).

### 2. Qué salió bien

- El primer commit contiene solo `PLAN.md`, `.gitignore` y `.gitattributes` (T01/R4), y cada
  módulo se integró con su rama y sus pull requests (#1 a #40): el historial se puede
  revisar commit a commit (L290).
- `ARCHITECTURE.md` se escribió como borrador el primer día y se completó con cada módulo:
  al cierre tiene las 9 casillas en `[x]` y todos los ADR contrastados con el código.
- Los tests corren contra PostgreSQL + PostGIS reales desde el principio (D18, R24): nunca
  hubo una sorpresa de «funciona en SQLite». La suite final son 327 tests.
- El orden M07 antes que M02 evitó re-estilizar las pantallas de autenticación.
- La documentación de la API (`docs/openapi.yaml`, OpenAPI 3.1) se hizo junto al endpoint
  (M06) y no se dejó para el final.

### 3. Qué costó más de lo estimado

- **M03:** estimado ~930 líneas y salieron ~2.100 con tests (D122, `size:exception`). Los
  tests dominan el volumen.
- **M02 y M04:** también superaron el presupuesto de 400 líneas por sub-rama (D66; M04,
  ~811 líneas en 9 commits).
- **M09:** la estimación era 5 h, pero sus PRs (#20 a #32 y #40) se merguearon el 23 entre
  las 04:29 y las 11:21: se llevó gran parte de la madrugada.
- **El calendario** subestimó la secuencia completa: el martes concentraba demasiado
  trabajo y se materializó el riesgo R27. Los builds de Docker en Windows (R8) también suman
  tiempo muerto.

### 4. Estimado vs real (horas)

Fuente prevista: las descripciones de los PR (PLAN §3). **No están registradas de forma
sistemática**: solo M01 y M07 dejaron tablas de tiempos parciales, y M04 se aproximó por
timestamps de commits (`RETRO-NOTAS.md`). Las horas de pared además no equivalen a horas
humanas: buena parte del trabajo se hizo con subagentes de IA en paralelo.

| Módulo | Estimado | Real registrado | Nota |
|---|---|---|---|
| M00 | 2,25 h | — | |
| M01 | 4,25 h | tabla parcial (PR #2) | parte se hizo en el sandbox nocturno |
| M07 | 2,5 h | tabla parcial (PR #3) | |
| M02 | 2 h | — | `size:exception` (D66) |
| M03 | 3,5 h | — | ~930 → ~2.100 líneas (D122) |
| M04 | 1,75 h | ~2 h 10 de sesión completa | aproximado por timestamps |
| M05 | 1,75 h | — | |
| M06 | 2,25 h | — | |
| M08 | 2,75 h | — | |
| M09 | 5 h | — | 12 PRs |
| M10 | 2,25 h | — | PRs #33 a #39 |
| M11 | 2,75 h | — | esta entrega |
| **Total** | **33 h** | **[sin registro completo]** | |

### 5. Calendario: planificado vs real

Horas locales (UTC−3), tomadas de los merges de git y de los PR.

| Día (plan) | Planificado | Real |
|---|---|---|
| Sáb 19 | M00, M01 | M00 (12:48) y M01 (23:11) ✅ |
| Dom 20 | M07, M02, M03 | Solo M07 (17:04) ❌ |
| Lun 21 | M04, M05, M06, M08, M09 (9.1) | M02 (16:28) y M08 (16:48); el resto no |
| Mar 22 | M09 (resto), M10, M11 | M03 (00:33), M04 (15:59), M05 (20:35) y M06 (21:54) |
| Mié 23 (reserva) | — | M09 (06:51 y 11:21), M10 (PRs #33-#39 en su tracker) y M11 (entrega) |

Desvío neto: ~1,5 días de atraso frente al plan, absorbidos por el día de reserva.

### 6. Discrepancias entre `PLAN.md` y la implementación

No son errores del plan: es el plan congelado (T02).
- Terminología: `ARCHITECTURE.md` dice «creación» donde el plan dice «alta» (`created_at`).
- Test runner: PHPUnit 12 (D18), no Pest. La imagen corre PHP 8.4, que cumple el 8.3+ del
  enunciado (L59).
- M02: el plan decía «Fortify sin vistas propias» (L89) y se terminaron vistas Blade propias.
- M03: el plan decía límites de validación desde configuración (L101) y se usaron constantes
  en `OutageRules`; `config/outages.php` quedó para límites de uso y bbox (D98).
- M03: el plan decía que cada Action revalida que siga activo (L102); el cierre de un
  reporte ya cerrado quedó idempotente (D108).
- M08: el plan hablaba de íconos empaquetados con Vite (L141); se usa `divIcon` (D80).
- M01: parte del trabajo se hizo de noche en el sandbox.

### 7. Qué haría distinto

- Presupuestar los módulos por líneas de tests incluidas: el plan subestimó el volumen real.
- No concentrar tres módulos en un día (domingo 20): el calendario se cumplió el sábado y se
  rompió el domingo.
- Registrar horas reales por PR desde el primer módulo: el plan lo pedía y no se cumplió, así
  que la comparación de horas de §4 queda incompleta.
- Reservar la instalación limpia con más margen que el día de la entrega.

### 8. Pendientes / fuera de alcance

- Funcionalidades opcionales: ninguna implementada (sección 10 del enunciado: solo con todo
  lo obligatorio en verde).
- Al escribir esta sección quedaban pendientes el merge final de M10 y de M11 a `main`, y el
  envío del correo de entrega con la URL del repositorio.

### 9. Anexo: línea de tiempo reconstruida (git + GitHub)

> No son horas de esfuerzo medidas: es la ventana de calendario entre el primer PR abierto y
> el último mergeado de cada módulo, sacada de los timestamps de `git` y de la API de GitHub.
> Se agrega para dejar la comparación planificado-vs-real lo más explícita posible con los
> datos que existen. Todo en UTC.

| Módulo | Estimado (este plan) | Ventana real | PRs |
|---|---|---|---|
| M00 | 2,25 h | 5 min | #1 |
| M01 | 4,25 h | 23 min | #2 |
| M07 | 2,5 h | 3 h 25 | #3 |
| M02 | 2 h | 19 h 07 (con pausa) | #4-#6 |
| M08 | 2,75 h | 5 min | #7 |
| M03 | 3,5 h | 6 min | #8 |
| M04 | 1,75 h | 13 h 39 | #9 |
| M05 | 1,75 h | 2 h 20 | #10-#14 |
| M06 | 2,25 h | 2 h 01 | #12-#19 |
| M09 | 5 h | 10 h 56 | #20-#32, #40 |
| M10 | 2,25 h | 1 h 09 | #33-#39, #43-#44 |
| M11 | 2,75 h | 22 min | #42 |
| Correcciones finales | — | 24 min | #45-#47 |

Ventana total: 19 dic 16:43 → 23 dic 16:40, unas **96 h de calendario** frente a las
**33 h estimadas** de trabajo.

**Por qué no se puede atribuir un tiempo por módulo.** Muchas tareas corrieron en paralelo,
con ramas simultáneas y subagentes de IA trabajando a la vez: M05 y M06 se solapan (PRs
#10-#19), M09 y M10 también (#29-#30 contra #33-#39), y M10 con M11 (#42 contra #43-#44).
Las ventanas se pisan y **no se suman**. Además, el trabajo con IA en paralelo no equivale a
horas humanas: M04 es el caso documentado en `RETRO-NOTAS.md` (~1 h 02 de implementación en
6 commits contra ~2 h 10 de sesión completa).

**La investigación también insume tiempo fuera de esas ventanas.** Varios módulos cuentan
con `INVESTIGACION.md` en `planificacion/modulos/MXX/` (M04, M05, M06, M09, M10 y M11),
generado en tareas asignadas para ejecutarse durante la noche. Ese tiempo de investigación
no aparece en la ventana del PR del módulo: cuando el módulo arrancaba, buena parte del
contexto ya estaba investigada. Es otra razón por la que la columna real no es comparable
uno a uno con la estimación.

Lo que sí se puede concluir: el plan subestimó el volumen (sobre todo por los tests) y el
calendario, que concentraba tres módulos en el domingo; lo que no falló fue la secuencia de
módulos ni la reserva del miércoles, que absorbió el atraso.

