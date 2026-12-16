# Documentación de prompts — Parchís online

Registro de los prompts relevantes que han guiado el desarrollo del proyecto,
agrupados por hito, junto con las decisiones tomadas y los commits asociados.

- **Proyecto:** Parchís online (Laravel 12 + Inertia/Vue 3 + TypeScript + Tailwind 4 + Reverb/Pusher).
- **Repositorio:** <https://github.com/GabrielCorrea05/parchis-online> (rama `wasmer`).
- **Periodo documentado:** 20 de noviembre de 2026 – 16 de diciembre de 2026.
- **Fuente:** sesiones locales de OpenCode para `C:\Users\gabri\Dev3`.
- **Última actualización:** 16 de diciembre de 2026.

> Los prompts se reproducen literalmente (incluidos errores tipográficos
> originales) en bloques de texto. Se han consolidado los mensajes repetidos por
> reenvío, se han omitido respuestas operativas triviales y se han redactado
> credenciales y secretos. Los mensajes internos de subagentes no se incluyen.

---

## 1. Índice cronológico

| Fecha     | Hito                                                   | Resultado principal                                    |
| --------- | ------------------------------------------------------ | ------------------------------------------------------ |
| 20 nov    | Fundación del proyecto, arquitectura y reglas cerradas | `AGENTS.md`, diseño del dominio                        |
| 20 nov    | Salas, sala de espera y tiempo real                    | Inertia/Vue, Reverb + Echo, tokens sin login           |
| 20 nov    | Motor de juego y acciones en servidor                  | `GameEngine`, `MovementValidator`, capturas, ganador   |
| 20 nov    | Tablero SVG, resultados, historial y rematch           | `/api/games/{code}/result`, pantalla final e historial |
| 20 nov    | Dirección visual (opción 2) y auditoría WCAG 2.2 AA    | Sistema de diseño CSS, a11y, pruebas axe               |
| 20–21 nov | Preparación de producción, despliegue y CI/CD          | README, Wasmer + Pusher, GitHub Actions                |
| 21–22 nov | Tablero clásico de 19×19, fases 1–3 y dados visibles   | Tablero definitivo, dado fijo y destacado              |
| 23–27 nov | Correcciones de tablero, fichas y sincronización       | Sync sin recargar, fichas independientes, estilos      |
| 4–10 dic  | Entrada al pasillo, casillas, turnos y bots            | Reglas ajustadas, bots con estrategia                  |
| 10–11 dic | Casillas especiales                                    | Estrella, sorpresa, turbo, trampa, escudo y ataque     |
| 11 dic    | Autenticación opcional, perfil e historial             | Invitados + cuentas, `players.user_id`, `/perfil`      |
| 11–14 dic | Indicador de turno, tiradas visibles y proporciones    | `TurnIndicator`, chips de dado, marco ajustado         |
| 14–16 dic | Despliegue final y corrección de empaquetado           | Paquete `0.2.6` activo en Wasmer                       |
| 16 dic    | Consulta sobre juego hyper-casual de mapa compartido   | Evaluación de cumplimiento (no implementado)           |
| 16 dic    | Documentación de prompts                               | Este documento                                         |

---

## 2. Prompts por hito

### 2.1 Fundación, arquitectura y reglas cerradas (20 nov)

**Prompt (14:50):**

```text
“Vamos a crear un parchís online en Laravel para 2 a 6 jugadores. Se juega desde el navegador, cada jugador en su máquina, con tiempo real mediante Laravel Reverb y Echo, y con base de datos para guardar partidas.

Reglas de diseño cerradas:

El tablero cambia según los jugadores: 3 brazos para 2 y 3 jugadores, 4 brazos para 4 jugadores y 6 brazos en forma de estrella para 5 y 6 jugadores.
Si hay brazos sin jugador, se dibujan igual pero sin fichas, y su salida funciona como casilla normal.
El tablero se define como datos de configuración parametrizados por número de brazos, no como tres tableros escritos a mano.
Es por turnos y el servidor es la única autoridad: tira el dado, valida movimientos, resuelve capturas y decide el ganador. El cliente solo envía acciones.
Sin login: cada jugador elige apodo y color. El primero que crea la sala es el host.
Las salas tienen un código corto. En la sala de espera todos ven la lista de jugadores y una previsualización del tablero que cambia en vivo al entrar o salir gente. Solo el host inicia (mínimo 2, máximo 6) y al iniciar el tablero queda fijado.
Hay un endpoint REST que devuelve el resultado de una partida.

Antes de escribir código, crea un archivo AGENTS.md que recoja todo esto y propón una arquitectura. No programes todavía.”
```

**Prompt (14:57) — reglas cerradas del juego:**

```text
“Redacta las reglas del juego de forma cerrada y sin ambigüedades y añádelas al AGENTS.md. Usa esta versión simplificada del parchís:

Se saca ficha de casa con un 5.
Un 6 da turno extra. Tres 6 seguidos hacen perder el turno.
Se captura al caer sobre una ficha rival, salvo en casillas seguras.
Si no hay ningún movimiento posible, se pasa el turno.
Gana quien primero mete sus 4 fichas en la meta.
Sin barreras ni bonus de captura o de llegada, que quedan como mejora opcional.

Señala qué has tenido que concretar tú y qué dudas quedan abiertas.”
```

**Prompt (15:01):** `elije tu lo q creas conveniente`

**Resultado:** se creó `AGENTS.md` como fuente de verdad de arquitectura,
reglas, modelo de datos, endpoints y decisiones cerradas. Más adelante el
alcance se simplificó a **2–4 jugadores con tablero clásico de 19×19** y se
eliminaron los brazos de 3 y 6 y los colores 5 y 6.

---

### 2.2 Salas y sala de espera (20 nov)

**Prompt (15:02):**

```text
“Ahora sí, implementa la primera parte del proyecto: las salas y la sala de espera. Sigue el AGENTS.md y la arquitectura que hemos acordado. Requisitos:

Pantalla de inicio donde el jugador elige apodo y color, y puede crear una sala o unirse con un código corto de 4 letras.
Al crear una sala, ese jugador pasa a ser el host. Al unirse, se valida que el código existe, que la partida no ha empezado y que hay menos de 6 jugadores.
Sala de espera con un canal de presencia de Reverb y Echo: todos ven en vivo la lista de jugadores, quién es el host, y cuándo alguien entra o sale.
Previsualización del tablero en la sala de espera, que cambia en vivo según el número de jugadores conectados: 3 brazos para 2-3, 4 brazos para 4 y 6 brazos para 5-6. Por ahora basta con una previsualización sencilla en SVG (el tablero definitivo vendrá después).
Solo el host ve el botón ‘Empezar partida’, que se activa con un mínimo de 2 jugadores. Al pulsarlo, el servidor marca la partida como iniciada, fija el número de brazos y avisa a todos los clientes.
Si el host se va de la sala de espera, el rol pasa a otro jugador y se avisa a todos.
Sin login: identifica a cada jugador con una sesión o un token guardado en el navegador, para que pueda recargar la página sin perder su sitio.
Todo lo que afecte al estado (crear, unirse, iniciar) lo valida el servidor. No te fíes del cliente.

Incluye migraciones y modelos necesarios, y algunos tests básicos del flujo (crear sala, unirse, sala llena, partida ya iniciada, iniciar con menos de 2 jugadores). Al terminar, dime cómo probarlo en local con dos pestañas del navegador y qué has dejado pendiente.”
```

**Prompt (15:50):** `al crear la sala falla y da error`

**Resultado:** flujo de salas con código de 4 letras, host, canal de presencia,
token de jugador y previsualización en vivo. El bug de creación de sala se
corrigió y quedó cubierto por tests.

---

### 2.3 Motor de juego en el servidor (20 nov)

**Prompt (15:58):**

```text
“Ahora implementa el motor del juego en el servidor, siguiendo las reglas cerradas del AGENTS.md y el tablero parametrizado por número de brazos. Requisitos:

Al iniciar la partida, crea las fichas de cada jugador (4 por jugador, en casa) y decide el orden de turnos y el color de cada jugador al azar si no se ha elegido.
Dado generado siempre por el servidor. Guarda cada tirada en el historial.
Cálculo de movimientos válidos para una tirada concreta: salir de casa con un 5, avanzar por el recorrido, entrar en el pasillo de meta, no pasarse de la meta y no poder mover a casillas bloqueadas.
Capturas: caer sobre una ficha rival fuera de una casilla segura la devuelve a casa. En casillas seguras no se captura.
Turno extra con un 6 y pérdida del turno con tres 6 seguidos.
Si no hay ningún movimiento válido, el turno pasa automáticamente al siguiente jugador.
Detección de ganador cuando un jugador mete sus 4 fichas en la meta, y cierre de la partida con el resultado guardado en la base de datos.
El motor debe funcionar igual con 3, 4 y 6 brazos, leyendo la configuración del tablero y sin código específico por número de brazos. Los brazos sin jugador se tratan como casillas normales.
Las acciones (tirar dado, mover ficha X) se rechazan si no es el turno del jugador, si la partida no está en curso o si el movimiento es ilegal.
Escribe el motor como una clase o servicio independiente de los controladores y de Reverb, para poder probarlo de forma aislada.
Incluye tests que cubran: salida con 5, captura, casilla segura, turno extra con 6, tres 6 seguidos, turno saltado, no pasarse de meta, victoria y los tres tipos de tablero (3, 4 y 6 brazos).

Al terminar, dime qué decisiones has tomado en los casos ambiguos, cómo ejecutar los tests y qué has dejado pendiente.”
```

**Resultado:** dominio puro (`app/Domain/Game`) con `GameEngine`,
`MovementValidator`, `CaptureResolver`, `WinnerResolver`, `BoardFactory`,
`DiceRoller` y DTOs planos. El motor no depende de Laravel ni del transporte.

---

### 2.4 Tiempo real con Laravel Reverb y Echo (20 nov)

**Prompt (16:02):**

```text
“Ahora conecta el motor del juego con el tiempo real usando Laravel Reverb y Echo. Sigue el AGENTS.md y la arquitectura acordada. Requisitos:

El cliente solo envía acciones: ‘tirar dado’ y ‘mover ficha X’. Nunca envía resultados ni posiciones.
El servidor valida cada acción con el motor (turno, estado de la partida, legalidad) y la rechaza con un error claro si no es válida.
Tras cada acción válida, el servidor emite a todos los jugadores de la partida el nuevo estado a través de un canal privado o de presencia: resultado del dado, ficha movida, capturas, turno extra, cambio de turno y fin de partida.
Define un contrato de eventos claro (nombre de cada evento y datos que lleva) y documéntalo en el AGENTS.md.
Al conectarse o recargar la página, el cliente recibe el estado completo de la partida, para poder reanudar sin perder nada.
Evita condiciones de carrera: si dos acciones llegan casi a la vez, solo se procesa la que corresponde al turno actual (usa transacciones o bloqueo de la fila de la partida).
Pasa de la sala de espera a la partida cuando el host la inicia: todos los clientes son redirigidos a la pantalla de juego automáticamente.
Crea una pantalla de juego mínima (sin estilo definitivo): lista de jugadores con el turno actual resaltado, botón de tirar dado, resultado del dado, lista de fichas movibles clicables y un registro de eventos. Lo justo para probar.
Incluye tests de las acciones fuera de turno, acciones ilegales y la emisión de eventos tras una acción válida.

Al terminar, dime cómo probarlo en local con dos o tres pestañas, qué eventos has definido y qué has dejado pendiente.”
```

**Resultado:** endpoints `GET /api/games/{code}`, `POST /roll`, `POST /moves`;
snapshot mutable con `version`; bloqueo por transacción + `Cache::lock`;
eventos con `broadcastAs` corto y omisión del tablero inmutable para respetar
el límite de 10 KB de Reverb/Pusher; sondeo cada 5 s como respaldo.

---

### 2.5 Tablero visual, resultados, historial y rematch (20 nov)

**Prompt (16:04) — tablero SVG definitivo:**

```text
“Ahora crea el tablero visual definitivo en Vue con SVG, sustituyendo la pantalla mínima de pruebas. Sigue el AGENTS.md y la configuración del tablero parametrizada por número de brazos. Requisitos:

El tablero se dibuja a partir de los datos de configuración (recorrido, salidas, casillas seguras, pasillos de meta y casas), sin componentes distintos por número de brazos. Debe verse correctamente con 3, 4 y 6 brazos.
Dibuja las 4 fichas de cada jugador en casa, en el recorrido, en el pasillo de meta o ya en la meta. Cada jugador se distingue por color, pero también por forma o número visible en la ficha.
Los brazos sin jugador se dibujan igual, sin fichas.
Dado animado con el resultado que envía el servidor. La animación es solo visual: el valor lo decide siempre el servidor.
Indicador claro de quién tiene el turno, con el nombre y el color del jugador.
Cuando es mi turno y he tirado, resalta solo las fichas que puedo mover y permite elegirlas con clic o toque. Las demás no son interactivas.
Movimiento de ficha animado casilla a casilla, y una animación distinta para las capturas. Las animaciones no deben bloquear la recepción de nuevos eventos del servidor: si llegan varios seguidos, se encolan y se muestran en orden.
Al recargar la página, el tablero se reconstruye desde el estado completo sin animaciones.
Panel lateral con jugadores, fichas en meta de cada uno y registro de eventos legible, por ejemplo ‘Marta ha sacado un 5 y ha sacado una ficha’.
El diseño debe adaptarse a pantalla de escritorio y móvil. El tablero se escala sin perder proporción.
Se puede jugar con ratón, teclado y pantalla táctil.

Al terminar, dime cómo probarlo con 2, 4 y 6 jugadores, qué decisiones visuales has tomado y qué has dejado pendiente.”
```

**Prompt (16:07) — resultados, pantalla final e historial:**

```text
“Ahora implementa los resultados de partida, la pantalla final y el historial. Sigue el AGENTS.md. Requisitos:

Al terminar una partida, el servidor guarda el resultado en la base de datos: ganador, ranking completo de jugadores (ordenado por fichas en meta y, en caso de empate, por progreso total de las fichas restantes), número de brazos, duración, número de turnos y fecha.
Endpoint REST GET /api/partidas/{codigo}/resultado que devuelve ese resultado en JSON. Si la partida no existe responde 404, y si aún está en curso responde con un estado claro (por ejemplo ‘en curso’) sin revelar información que no deba verse. Documenta el formato de respuesta en el AGENTS.md.
Pantalla final que aparece automáticamente para todos los jugadores cuando termina la partida: ganador destacado, ranking, estadísticas sencillas (turnos, duración, capturas hechas por cada jugador) y un botón para volver a jugar.
‘Volver a jugar’ lleva a la sala de espera de una nueva partida con los mismos jugadores, y el host sigue siendo el mismo. Si prefieres otra solución más sencilla, propónmela y explícame por qué.
Si alguien entra al enlace de una partida ya terminada, ve directamente la pantalla final con el resultado guardado, sin intentar reconectar a la partida.
Historial de partidas terminadas: una página con la lista (fecha, ganador, número de jugadores, duración) y acceso al detalle de cada una. Sin necesidad de login: puede ser una lista pública de las últimas partidas.
Incluye tests del endpoint (partida terminada, en curso e inexistente), del cálculo del ranking y del guardado del resultado al ganar.

Al terminar, dime cómo probarlo, un ejemplo de la respuesta JSON del endpoint y qué has dejado pendiente.”
```

**Prompt (16:19):** `hacme pruebas y dime q tal va el juego`

**Resultado:** tablero SVG data-driven, piezas con color + número/forma,
dado animado, panel de jugadores y registro de eventos; `game_results`,
ranking, rematch por clonación de sala, ruta `/api/partidas/{code}/resultado`
(alias de `/api/games/{code}/result`), pantalla final e historial público.

---

### 2.6 Dirección visual y auditoría de accesibilidad (20 nov)

**Prompt (16:23):**

```text
“Ahora mejora la estética de todo el juego. Sigue el AGENTS.md. Primero propón, sin programar, tres direcciones visuales distintas (por ejemplo: juego de mesa de madera cálido, estilo plano y moderno, o pixel art retro). Para cada una describe paleta de colores, tipografías, estilo de fichas, dado y tablero, y tono general. Recomienda una y espera mi respuesta antes de implementar.

Cuando elija una dirección, impleméntala en todas las pantallas con estos requisitos:

Sistema de diseño: define variables CSS (colores, espaciados, radios, sombras, tipografías) en un único lugar y úsalas en todos los componentes, sin colores escritos a mano por el código.
Pantallas a cuidar: inicio (crear o unirse), sala de espera, partida, pantalla final e historial. Que se vean como parte del mismo juego.
Colores de jugador: una paleta de 6 colores bien distinguibles entre sí. Cada color va siempre acompañado de una forma o símbolo propio, para no depender solo del color.
Tablero: casillas normales, seguras, salidas, pasillos de meta y casas fáciles de distinguir de un vistazo, también para personas con daltonismo.
Animaciones: transiciones suaves entre pantallas, rebote o brillo al sacar un 5 o un 6, efecto especial en capturas y celebración al ganar. Que sean discretas y no ralenticen el juego.
Modo claro y oscuro: respeta la preferencia del sistema y permite cambiarlo a mano.
Estados cuidados: botones con estados de hover, foco, deshabilitado y carga; mensajes de error y de espera amigables; indicador de conexión visible.
Responsive: que se vea bien en móvil, tableta y escritorio.
Sonido opcional: efectos sencillos para dado, movimiento y captura, desactivados por defecto, con un botón visible para activarlos.
Sin imágenes con derechos de autor: usa SVG propios, formas, o recursos con licencia libre, e indica cuáles y de dónde.

Al terminar, dime qué decisiones visuales has tomado, qué recursos externos has usado (fuentes, iconos, sonidos) con su licencia y qué has dejado pendiente.”
```

**Prompt (16:24):** `la opcion 2`

**Prompt (16:41):** `necesito q me arregles la pagina principal q se ve mal`

**Prompt (16:46) — auditoría de accesibilidad:**

```text
“Ahora haz una auditoría de accesibilidad de todo el juego y corrige lo que falte. Sigue el AGENTS.md y apunta a cumplir WCAG 2.2 nivel AA. Primero dame una lista de los problemas que encuentres, ordenados por gravedad, y luego corrígelos. Áreas a revisar:

Teclado: todo el juego se puede usar solo con teclado, incluidas las pantallas de inicio, sala de espera, partida y final. Orden de tabulación lógico, foco siempre visible y sin trampas de foco. En el tablero, las fichas movibles se pueden recorrer y elegir con teclado (flechas o tabulador, y Enter o espacio para confirmar). Añade atajos opcionales y documentados, por ejemplo una tecla para tirar el dado.
Lectores de pantalla: HTML semántico, etiquetas ARIA donde hagan falta y textos alternativos. Cada ficha tiene un nombre accesible que dice a quién pertenece, dónde está y si se puede mover (por ejemplo ‘Ficha 2 de Marta, en el recorrido, casilla 14, se puede mover’). Cambios de turno, resultado del dado, capturas, desconexiones y fin de partida se anuncian con regiones aria-live, sin saturar al usuario con anuncios repetidos. Añade una opción para consultar el estado del tablero en formato texto o tabla.
Color y contraste: contraste mínimo 4.5:1 para texto y 3:1 para elementos de interfaz y piezas del tablero, en modo claro y oscuro. Nada depende solo del color. Comprueba los 6 colores de jugador y explica cómo has verificado el contraste.
Movimiento y sonido: respeta prefers-reduced-motion y ofrece un interruptor propio para reducir animaciones. Nada parpadea más de 3 veces por segundo. Los sonidos siguen desactivados por defecto y nada depende solo del sonido.
Texto y zoom: el texto se puede ampliar hasta el 200 % sin perder contenido ni funcionalidad, y no se usan tamaños fijos en píxeles para el texto. Opción de tamaño de texto en los ajustes.
Tiempo: el temporizador de turno es accesible (se anuncia de forma moderada, no cada segundo) y permite avisar al jugador antes de agotarse. Valora y propón una opción para ampliar el tiempo por turno en los ajustes de la sala.
Táctil: objetivos táctiles de al menos 44x44 px, incluidas las fichas, aunque el dibujo sea más pequeño. Nada requiere gestos complejos.
Formularios y errores: etiquetas visibles asociadas a cada campo, mensajes de error claros, asociados al campo y anunciados, y sin depender solo del color.
Idioma y estructura: atributo lang correcto, títulos de página descriptivos, jerarquía de encabezados coherente y enlace ‘saltar al contenido’.
Pruebas: añade pruebas automáticas de accesibilidad (por ejemplo con axe) para las pantallas principales y explica qué comprobaciones tendré que hacer a mano.

Al terminar, dame la lista de cambios, qué has verificado y cómo, y qué limitaciones de accesibilidad quedan pendientes.”
```

**Resultado:** dirección visual «plano moderno accesible» con variables CSS,
modo claro/oscuro, movimiento reducido y sonido Web Audio opcional; mejoras
de teclado, foco, regiones `aria-live`, vista de estado en tabla, contraste y
pruebas axe/Vitest. El temporizador de turno quedó fuera de alcance en las
reglas cerradas posteriores; la paleta se redujo a 4 colores con el tablero
clásico.

---

### 2.7 Preparación para producción, despliegue y CI/CD (20–21 nov)

**Prompt (17:36):**

```text
“Ahora prepara el proyecto para desplegarlo online y para que otra persona pueda instalarlo y ejecutarlo. Sigue el AGENTS.md. Antes de programar, propón las opciones de despliegue viables para una app Laravel con Reverb (WebSockets), cola y scheduler, compara ventajas, coste y dificultad, y recomienda una. Espera mi respuesta antes de implementar. Después, cubre:

Configuración de producción: variables de entorno documentadas en un .env.example completo (sin secretos reales), APP_DEBUG desactivado, base de datos de producción (MySQL o PostgreSQL), caché de configuración y rutas, y compilación de los assets del frontend.
Tiempo real en producción: cómo se ejecuta Reverb, cómo se conecta el cliente por HTTPS/WSS (sin contenido mixto), y qué cambia si se usa Pusher en lugar de Reverb. Indica los puertos y la configuración del proxy inverso si hace falta.
Procesos en segundo plano: cómo se ejecutan el worker de colas, el scheduler y Reverb de forma permanente (por ejemplo con Supervisor, systemd o el sistema de la plataforma) y cómo se reinician tras un despliegue.
Seguridad básica: orígenes permitidos para WebSockets, límite de peticiones (rate limiting) en crear sala, unirse y acciones de juego, y comprobar que no se expone ningún dato interno ni secreto.
Datos de ejemplo y limpieza: un seeder o comando para una partida de demostración, y una tarea programada que borre salas abandonadas.
Prueba de humo: una lista de comprobaciones para ejecutar tras desplegar (crear sala, unirse desde otro dispositivo, jugar un turno, ver el resultado en el endpoint).
README claro con: descripción del juego y reglas, capturas, requisitos (versiones de PHP, Composer, Node), instalación en local paso a paso, cómo lanzar todo en desarrollo (servidor, Reverb, cola, Vite), cómo ejecutar los tests, estructura del proyecto, documentación del endpoint REST, guía de despliegue, decisiones de diseño y limitaciones conocidas.
Script o comando único para levantar el entorno de desarrollo, si es razonable.

Al terminar, dime cómo desplegarlo paso a paso, qué has comprobado y qué has dejado pendiente.”
```

**Prompts operativos de despliegue (20–21 nov):**

- `cual es gratis y mas facil de usar` / `confirmo`
- `que tienes pendiente de correjir y de cambiar dimelo` / `puedes correjirlos?`
- `giame paso a paso`
- `ya esta hehco pero te lo paso igual https://github.com/GabrielCorrea05/parchis-online.git`
- `laravel cloud es de pago mensual`
- `paso a paso subirlo en wasmer`
- `channels o beams` / `el cluster si soy de españa cual?`
- `donde pego los 4 valores del pusher`
- `[credenciales de Pusher redactadas]`
- `no entiendo q tengo q hacer` / `como se q se instalara en wasmer` /
  `he iniciado sesion en wasmer y tengo q hacer el paso dos del gir clone etc`
- `me lo puedes dejar preparado para copiar y pegar?`
- Errores de despliegue pegados (paquete inexistente, 500 al arrancar,
  secretos, error de subida a R2), `ya tengo la app desplegada`,
  `que tengo q hacer ahora`, `funciona`.
- **Prompt (21 nov, 19:01):**
  `quiero q por cada push q se haga a git se suba a wasmer si pasa los tests`
- Aclaraciones: `wasmer-cli este es el nombre del tocken`,
  `me salta error en el test instalar dependencias de node`.

**Resultado:** `.env.example`, README completo, rate limiting, comando de
limpieza, seeder demo, guía de despliegue en Laravel Cloud y alternativa
gratuita Wasmer Edge + Pusher; flujo de GitHub Actions que ejecuta tests y
despliega en Wasmer tras push.

---

### 2.8 Fases 1–3: sala de espera, tablero real y dado visible (21 nov)

**Prompt (12:44) — tres cambios en orden estricto:**

```text
"Necesito tres cambios, en este orden estricto. Sigue el AGENTS.md. No pases a la siguiente fase hasta que yo confirme que la anterior funciona.

FASE 1: arreglar la sala de espera (urgente).
Síntoma: cuando creo una sala y otro jugador se une, no aparece en la lista del host, y por eso no veo el botón 'Empezar partida'. Pasa en [local / despliegue / ambos]. Al recargar la pestaña del host [aparece / no aparece]. Error en la consola del navegador: [pega el error exacto o escribe 'ninguno']. Reverb [está / no está] corriendo y el worker de colas [está / no está] corriendo.
Antes de cambiar nada, revisa el flujo completo de unirse a una sala (petición, guardado, evento emitido, si va por cola o inmediato, autorización del canal de presencia para jugadores sin login identificados por sesión o token, nombres de canal y evento en servidor y cliente, configuración de Echo y variables de entorno) y explícame la causa probable. Luego corrígelo. Además: el botón 'Empezar partida' debe ser siempre visible para el host, deshabilitado si hay menos de 2 jugadores y con el texto 'Faltan jugadores para empezar'. Para los demás, muestra 'Esperando a que [nombre del host] inicie la partida'. Añade un test que reproduzca el fallo. Al terminar, dime cómo probarlo con una pestaña normal y otra de incógnito y para.

FASE 2: tablero de parchís español real (solo tras confirmar la Fase 1).
El tablero de 4 brazos debe ser el del parchís español real. Verifica contra las reglas oficiales y dime si algo de lo que sigue es incorrecto: 68 casillas en el recorrido exterior, 12 casillas seguras (incluidas las 4 salidas), salidas de cada color en las casillas 5, 22, 39 y 56, casa de cada color en una esquina con sus 4 fichas, pasillo de meta propio de cada color y casilla de meta en el centro. Dibújalo con aspecto de parchís clásico: brazos en cruz con casillas rectangulares en tres filas, colores en casas y pasillos, casillas seguras marcadas con un símbolo (por ejemplo una estrella, no solo color) y salidas visibles. Antes de programar, muéstrame cómo calcularás las coordenadas. Mantén la configuración parametrizada: los tableros de 3 y 6 brazos deben seguir funcionando con las mismas reglas, adaptando la geometría. Haz que el motor use los números reales del tablero de 4 brazos, y que los tests sigan pasando. Al terminar, dime cómo comprobar que una ficha da la vuelta completa y entra en su pasillo, y para.

FASE 3: dados visibles (solo tras confirmar la Fase 2).
Muestra siempre el dado en un lugar fijo y destacado del tablero, con un botón grande 'Tirar dado' que solo se activa en mi turno. Al tirar, animación corta del dado rodando que termina mostrando la cara que decidió el servidor (la animación es solo visual). Tras la tirada, el dado conserva el resultado hasta el siguiente turno, también para los demás, con el nombre de quien ha tirado. Caras con puntos en SVG, buen contraste en modo claro y oscuro. Respeta 'reducir movimiento' (sin animación, solo el resultado). Anuncia el resultado con aria-live. Funciona con ratón, teclado y táctil. Si el dado ya existía y no se veía, explícame primero por qué. Mantén 1 solo dado, sin cambiar las reglas.

Empieza solo por la Fase 1."
```

**Confirmaciones y seguimiento:** `empiaza la fase 2`,
`fase 3 acttivada`, `no se ve en wasmer`,
`y ademas no cuando le doy a listo no empieza la partida`,
`en local tampoco veo cambios`,
`cuando acabes me gustaria q cambiaras el mapa como uno de parchis real`,
`modificas el mapa como te he dicho y subelo a wasmer`,
`no veo cambios en wasmer`.

**Resultado:** commits `0257f5e` (Fase 1), `46be87d` (Fase 2), `d69adaf`
(Fase 3), `bf67466` (navegación al tablero) y correcciones de sincronización
de Echo/CSRF.

---

### 2.9 Tablero clásico definitivo de 19×19 y alcance 2–4 jugadores (21–22 nov)

**Prompt (21 nov, 22:52) — primer tablero clásico de 4 brazos:**

```text
"Quiero sustituir el tablero actual (redondo, de 3 brazos) por un tablero de parchís clásico, como el de la imagen de referencia que adjunto. Sigue el AGENTS.md. Antes de programar, muéstrame cómo calcularás las coordenadas de las casillas y espera mi confirmación.

Tablero de 4 brazos (para 2, 3 y 4 jugadores):

Forma de cruz con cuatro brazos de 3 filas de casillas rectangulares. La fila central de cada brazo es el pasillo de meta del color correspondiente, y las filas laterales son el recorrido.
68 casillas numeradas en el recorrido exterior, con el número visible y legible (sin texto al revés, aunque en la imagen esté girado).
12 casillas seguras: las 4 salidas y otras 8, marcadas con un símbolo (círculo o estrella), no solo con color. Posiciones: 5, 12, 17, 22, 29, 34, 39, 46, 51, 56, 63 y 68.
Salidas en las casillas 5 (amarillo), 22 (azul), 39 (rojo) y 56 (verde), coloreadas.
Casa de cada color: círculo grande en su esquina con las 4 fichas dentro.
Centro con cuatro triángulos de colores, que es la meta.
Colores de las casas y pasillos como en la referencia, con contraste suficiente y sin depender solo del color (forma o número en las fichas).
Los colores sin jugador se dibujan igual, sin fichas.

Tablero de 6 brazos (5 y 6 jugadores): adapta la misma geometría y estilo a una estrella de 6 brazos, con las mismas reglas.

Requisitos técnicos:

Elimina el tablero de 3 brazos y su configuración. Con 2 o 3 jugadores se usa el de 4 brazos. Actualiza la previsualización de la sala de espera, el texto de las reglas y los tests.
Mantén la configuración parametrizada por datos. Las coordenadas salen de la configuración, sin componentes distintos por número de brazos.
Revisa que el motor use los números reales del tablero de 4 brazos y que los tests sigan pasando. Verifica contra las reglas oficiales y dime si algo de lo que te pido es incorrecto.
Debe verse bien en móvil y escritorio, y mantener la accesibilidad (casillas y fichas con nombre accesible, teclado, modo claro y oscuro).

Al terminar, dime cómo comprobar que una ficha da la vuelta completa, entra en su pasillo y llega a la meta, y qué has dejado pendiente."
```

**Prompt (22:55):**
`corrijeme tambien, falla al iniciar la partida salta error 404 host solo puede iniciar la partida aunque sea el host`

**Prompt (22 nov, 13:29) — tablero 19×19 y alcance 2–4 jugadores:**

```text
"El tablero que has dibujado NO es un parchís. Quiero el tablero de parchís español clásico, igual que la imagen docs/referencia-tablero.png. Ábrela y úsala como referencia visual. Sigue el AGENTS.md.

Cambio de alcance: el juego pasa a ser de 2 a 4 jugadores, con solo 4 colores (amarillo, azul, rojo y verde). Elimina los tableros de 3 y 6 brazos, los colores 5 y 6 y todo lo que dependa de ellos (configuración, previsualización de la sala, límite de jugadores, reglas y tests). Con 2 o 3 jugadores se usa el mismo tablero, y los colores sin jugador se dibujan igual, sin fichas.

Geometría exacta (cuadrícula de 19x19 casillas):

Cruz formada por cuatro brazos de 3 casillas de ancho y 8 de largo, alrededor de un centro de 3x3.
Las cuatro esquinas de 8x8 son las casas, una por color. Cada casa es un círculo grande del color del jugador, con las 4 fichas dentro y un círculo blanco central decorativo.
Cada brazo tiene 17 casillas de recorrido: 7 en la columna izquierda, 7 en la derecha y 3 en la punta (la de en medio es la casilla del extremo). 4 brazos x 17 = 68.
La columna central de cada brazo son 7 casillas de pasillo de meta, coloreadas con el color del jugador de ese brazo.
El centro 3x3 se dibuja como cuatro triángulos de colores que se juntan en el punto central. Esa es la meta.
Recorrido exterior numerado del 1 al 68 siguiendo el sentido de la imagen. El 1 está en la esquina inferior del brazo de abajo, a la derecha de su columna central.
Casillas seguras: 5, 12, 17, 22, 29, 34, 39, 46, 51, 56, 63 y 68, marcadas con un símbolo (estrella o círculo) y no solo con color.
Salidas: amarillo en la 5, azul en la 22, rojo en la 39 y verde en la 56, coloreadas con su color.
Cada color entra a su pasillo de meta desde la casilla 68 (amarillo), 17 (azul), 34 (rojo) y 51 (verde), como en la imagen. Comprueba esto contra la referencia y las reglas oficiales y dime si algo es incorrecto.
Los números deben verse siempre derechos y legibles, aunque en la imagen de referencia algunos estén girados.
Fondo blanco y casillas con borde fino, sin sombreados ni fondos de color ajenos al juego, para parecerse a la referencia. Marco exterior de madera.

Trabaja en dos pasos:

Primero solo el dibujo estático. Crea una vista de prueba con el tablero vacío, sin fichas ni lógica. Antes de programar, explícame cómo calculas las coordenadas (casilla de la cuadrícula por número de recorrido). Para y espera mi confirmación.
Después conecta fichas, dados, movimiento y animaciones con el tablero nuevo, adaptando el motor a los números reales (68 casillas, salidas, entradas a meta) y manteniendo los tests en verde.

Mantén accesibilidad: casillas y fichas con nombre accesible, uso con teclado, modo claro y oscuro (los colores de las casas deben tener contraste suficiente) y escalado en móvil. Al terminar el paso 1, enséñame cómo abrir la vista de prueba."
```

**Confirmación (16:29):** `CONFIRMO`

**Resultado:** commit `8b865be` (tablero 19×19 estático y alcance 2–4),
adaptación del motor y de `BoardFactory` al recorrido antihorario de 68
etiquetas (`1..68`), con salidas 5/22/39/56, 12 seguras y pasillos de 7.

---

### 2.10 Correcciones de tablero, fichas, inicio y sincronización (22–27 nov)

**Prompts destacados (22–24 nov):**

- `no va el boton de iniciar partida y remarca con el color de cada persona su base y su recorrido`
- `el boton de empezar aparece pero no te lleva a la partida no funciona en ese sentido`
- `arreglame los bordes del parchis en la sala de espera q se sobresale y las fichas q sean como las figuritas`
- `haz el push y eso`
- `no has arreglado q el mapa del parchis se sale del tablero`
- `tmb quiero q me arregles q el tablero se actualice en tiempo real, cuando tiro un dado tengo que hacer f5 para poder tirar el dado en la otra pestaña. y ademas revisame si el dado es aleatorio pq simepre me sale 6`
- `haz 100 tiradas y dime los % de los numeros q salen`
- `perfecto hazme un test general y dime mejoras y fallos`
- `arreglame los fallos y dime despues q vas a hacer en las mejoras`
- `haz las mejoras te doy permiso`
- `has tardado pco comprueba todo y cuando acabes subelo todo a github`

**Prompts destacados (27 nov):**

- `cuando estamos en la partida y yo tiro el dado no se actualiza en la pantalla del otro y tengo q apretar f5`
- `arreglame las fichas que se bugea y hacen animaciones bugeadas`
- `haz los cambios lo de no actualizar no esta arreglado`
- `hay unqa ficha encima de otra y estan bugs, el mapa se sale de los bordes , el dado no se actualiza en tiempo real y se tiene q recargar arreglalo todo`
- `git push` / `lo tienes q subir a github`

**Resultado:** commits `5411abf` (auth de Echo), `fe0bc90` y `4f361b5`
(Vite en tests), `176c365` (no versionar `public/build`), `e0e0d20` (sync en
409 y verificación), `b5cee8a` (CSRF en canales privados), `be20cda` y
`d3a8a06` (fichas solapadas, animaciones y contención del tablero),
`6b1b05b` (resync al reconectar), `6837d62` y `b30d4ee` (marco y piezas).

---

### 2.11 Reglas de entrada al pasillo, casillas iniciales y turnos (4–10 dic)

**Prompt (4 dic, 14:25) — casillas dentro del marco:**

```text
Corrige el diseño y posicionamiento de las casillas del tablero. Actualmente algunas casillas sobresalen del marco del tablero. Quiero que todas queden perfectamente dentro de los límites, manteniendo las proporciones, los márgenes y la alineación del recorrido. Asegúrate de que el tablero sea responsive y que las casillas mantengan su posición correcta cuando cambia el tamaño de la pantalla
```

**Prompt (14:49) — cuatro fichas iniciales independientes:**

```text
Corrige el sistema de posicionamiento de las fichas iniciales. Cada jugador debe tener exactamente 4 fichas independientes y deben de estar situadas en su sitio. Actualmente aparecen 3 porque la ficha 0 y la ficha 1 estan una encima de la otra parece que estan detectando la misma posición inicial. Cada ficha debe tener un identificador único y una posición inicial independiente.
Comprueba que cada color tenga exactamente 4 fichas, ninguna ficha se superponga accidentalmente con otra, cada ficha pueda seleccionarse y moverse individualmente, las posiciones iniciales se mantengan correctamente después de actualizar la página o reiniciar la partida.
```

**Prompt (15:07) — turnos automáticos sin recargar:**

```text
Corrige el sistema de turnos y la actualización automática de la partida. Actualmente, cuando jugamos contra otro jugador, al terminar un turno la interfaz no se actualiza correctamente y tenemos que actualizar la página para poder tirar otra vez. Quiero que los turnos funcionen automáticamente y en tiempo real, sin necesidad de recargar la página. Revisa la actualización del jugador activo, la actualización del resultado del dado, el movimiento de las fichas, la actualización del estado de la partida, la sincronización entre los jugadores. Cuando un jugador termine su turno, el siguiente debe poder jugar inmediatamente y ver los cambios sin actualizar la página. Importante: no soluciones el problema haciendo que se recargue automáticamente toda la página. Quiero una actualización reactiva del estado del juego.
```

**Prompt (15:35, reenviado el 10 dic) — entrada al pasillo final:**

```text
Corrige el sistema de entrada de las fichas al pasillo final del Parchís. Actualmente, cuando una ficha completa la vuelta al tablero y llega a la casilla donde debería entrar en su pasillo de meta, el juego no realiza la transición correctamente. En lugar de entrar directamente en el recorrido final de su color, sigue permitiendo que avance por el recorrido exterior y acaba entrando en un turno posterior. Quiero que revises la lógica de movimiento y detección de la entrada al pasillo final. Comportamiento esperado:
Cada ficha debe completar correctamente su recorrido exterior.
Al llegar a su casilla de entrada, debe pasar directamente al pasillo final de su propio color.
No debe continuar dando vueltas por el tablero exterior.
Una vez dentro del pasillo, debe avanzar hasta la meta respetando las tiradas necesarias.
No debe poder sobrepasar la meta si las reglas requieren una tirada exacta.
Comprueba también que el cambio de recorrido funcione correctamente para los cuatro colores y que no afecte al movimiento de las demás fichas. Importante: no modifiques el diseño del tablero ni las reglas que ya funcionan. Corrige únicamente la lógica de movimiento y transición al pasillo final.
```

**Resultado:** commits `7b1af8b` (casillas dentro del marco), `ca086b2`
(cuatro huecos independientes), `e844b4e` (sincronización reactiva de turnos)
y `792f686` (entrada directa al pasillo al completar la vuelta).

---

### 2.12 Bots controlados por IA (10 dic)

**Prompt (15:55):**

```text
Implementa un sistema de bots controlados por inteligencia artificial para completar las partidas de Parchís. Quiero que el juego permita rellenar automáticamente los espacios disponibles con bots.
Ejemplos:
1 jugadores + 3 bots
2 jugadores + 2 bots
3 jugadores + 1 bot
4 jugadores sin bots
Los bots deben jugar automáticamente cuando sea su turno, tirar el dado, seleccionar una ficha válida y realizar el movimiento correspondiente. La IA debe respetar todas las reglas del Parchís y no realizar movimientos ilegales. Quiero que los bots analizen las opciones y busquen ventajas estratégicas, como comer rivales o proteger sus fichas. Los bots deben jugar sin intervención humana y sin bloquear la partida.
```

**Prompt (16:21):** `php artisan migrate`

**Resultado:** commit `25cd6d8`. Los asientos libres se completan con bots al
iniciar (1+3, 2+2, 3+1, 4+0); los bots usan las mismas reglas del motor,
`BotStrategy` elige la acción y `BotTurnService` resuelve sus turnos en cadena
tras cada acción humana, con broadcast de sus tiradas y movimientos.

---

### 2.13 Casillas especiales (10–11 dic)

**Prompt (reenviado varias veces; texto consolidado):**

```text
Quiero ampliar el Parchís clásico con casillas especiales inspiradas en Mario Party y Wii Party.
Añade un sistema de casillas especiales repartidas por el tablero y que cada partida se vayan cambiando aleatoriamente:
-Casilla estrella: obtienes cualquier recompensa aleatoriamente
-Casilla sorpresa: puedes ir o 3 hacia delante o 3 hacia detrás
-Casilla turbo: obtienes un movimiento adicional
-Casilla trampa: vas hacia detrás las posiciones que te toquen
-Casilla escudo: te proteges si alguien te ataca
-Casilla ataque: puede atacar a otra ficha y hacer que retroceda 3 casillas
Las casillas especiales deben tener diseños visuales diferentes, fácilmente reconocibles y coherentes con el estilo del tablero. Quiero que los eventos se activen al caer sobre una casilla especial y que aparezcan animaciones o ventanas explicando qué ha sucedido. Importante: mantén las reglas clásicas del Parchís como base y haz que las casillas especiales sean una mecánica adicional que se pueda activar o desactivar al crear la partida.
```

**Prompt (11 dic, 14:46):** `primero arreglame q cuando empiezo la partida me sale error 500`

**Resultado:** commit `5c15479`. Reparto aleatorio por partida en
`special_layout`, congelado en `board_config.specialCells`; activable con
`special_tiles_enabled`; efectos solo al caer, sin encadenar; elección de
sorpresa/ataque en `state.pendingChoice`; resolución automática de bots con
`BotStrategy`; aviso animado y ventana de elección; migración automática
corregida.

---

### 2.14 Autenticación opcional, perfil e historial (11 dic)

**Prompt (15:15):**

```text
Quiero implementar un sistema de usuarios en mi juego de Parchís, pero el registro NO debe ser obligatorio. Los jugadores deben poder disfrutar del juego sin necesidad de crear una cuenta.
Quiero que la pantalla inicial tenga tres opciones principales:
1. Jugar como invitado
Permitir entrar directamente al juego sin registrarse ni iniciar sesión.
Poder jugar contra otros jugadores y contra bots.
No pedir correo electrónico ni contraseña.
Permitir configurar la partida normalmente.
Guardar temporalmente las preferencias y el progreso de la sesión cuando sea posible.
Mostrar que las estadísticas del invitado no están vinculadas a una cuenta.
2. Iniciar sesión
Acceder mediante correo electrónico o nombre de usuario y contraseña.
Mantener la sesión iniciada al volver a abrir el juego.
Recuperar las estadísticas y el perfil del usuario.
3. Crear cuenta
Nombre de usuario.
Correo electrónico.
Contraseña.
Confirmación de contraseña.
Validar que el correo y el nombre de usuario no estén registrados.
Guardar de forma segura las credenciales.
4. Perfil de usuario (solo para usuarios registrados)
Cada usuario tendrá:
Nombre de usuario.
Partidas jugadas.
Partidas ganadas.
Historial de partidas.
5. Guardado de progreso
Los usuarios registrados conservarán sus estadísticas entre sesiones y dispositivos.
Los invitados podrán jugar sin cuenta, pero sus estadísticas no se guardarán permanentemente en un perfil.
No bloquear ninguna funcionalidad del juego por no estar registrado.
6. Diseño
Quiero una interfaz moderna, colorida y acorde con la estética del Parchís. La pantalla inicial debe mostrar claramente las tres opciones: Jugar como invitado, Iniciar sesión y Crear cuenta.
IMPORTANTE:
El registro debe ser completamente opcional.
No obligues a iniciar sesión para jugar.
No modifiques las reglas ni el funcionamiento actual del Parchís.
Antes de implementar nada, analiza la arquitectura y las tecnologías actuales del proyecto.
Integra el sistema de autenticación sin reconstruir el juego desde cero.
Asegúrate de que tanto invitados como usuarios registrados puedan disfrutar de todas las modalidades de juego.
```

**Prompt (15:29):** `subelo todo`

**Resultado:** commit `8da4f2f`. Guard `web` con sesión y `remember_token`;
`AuthController`, `ProfileController`, `GetUserProfile`; `/login`,
`/register`, `/logout`, `/perfil`; `players.user_id` nullable; estadísticas e
historial calculados al vuelo desde partidas terminadas; la revancha clona
también `user_id`; invitados sin fila en `users`; 101 tests PHP en verde.

---

### 2.15 Indicador de turno, tiradas visibles y proporciones del tablero (11–14 dic)

**Prompt (16:19; reenviado el 14 dic, texto consolidado):**

```text
Quiero realizar tres mejoras importantes en mi juego de Parchís. Analiza el código actual y aplica los siguientes cambios sin modificar las reglas ni romper funcionalidades existentes.
1. Indicador visual de quién tiene el turno
Quiero que sea muy fácil identificar qué jugador debe jugar en cada momento.
Resaltar visualmente al jugador que tiene el turno.
Añadir un borde luminoso o una animación suave alrededor de su nombre, avatar o zona de jugador.
Mostrar un mensaje visible como «¡ES TU TURNO!» cuando le corresponda jugar al usuario.
Cuando sea el turno de otro jugador, mostrar «Turno de [nombre del jugador]».
Actualizar automáticamente el indicador cuando cambia el turno.
Si el jugador es un bot, mostrar que está pensando o realizando su movimiento.
2. Mostrar el resultado de cada tirada de dados
Quiero que todos los jugadores puedan ver qué número ha sacado cada participante al tirar el dado.
Mostrar visualmente el resultado del dado junto al jugador que ha realizado la tirada.
Identificar claramente quién ha sacado cada número.
Mantener visible el último resultado de cada jugador durante el turno correspondiente.
Añadir una pequeña animación cuando se lance el dado.
Mostrar un mensaje como «Iker ha sacado un 5».
Cuando un bot tire el dado, mostrar también su resultado.
Actualizar la información automáticamente para todos los jugadores, sin necesidad de recargar la página.
La información debe estar sincronizada entre todos los participantes de la partida.
3. Corregir las proporciones del tablero respecto al fondo marrón
Actualmente el tablero no tiene unas proporciones visuales correctas respecto al fondo marrón que lo rodea.
Quiero corregir completamente su distribución visual.
Ajustar el tamaño del tablero para que quede proporcionado respecto al fondo marrón.
Centrar perfectamente el tablero en su espacio.
Evitar que quede demasiado pequeño o demasiado grande.
Mantener márgenes equilibrados alrededor de los cuatro lados.
Evitar que el tablero sobresalga del fondo o quede desalineado.
Mantener las proporciones originales del tablero, sin deformarlo.
Hacer que el diseño sea responsive y se adapte correctamente a diferentes resoluciones de pantalla.
Comprobar que las casillas, fichas, dados y zonas de los jugadores mantengan sus posiciones correctas después de modificar el tamaño.
IMPORTANTE
Antes de realizar los cambios, analiza cómo están construidos actualmente el tablero, los jugadores, los dados y el sistema de turnos.
No reconstruyas el proyecto desde cero.
No cambies las reglas del Parchís ni elimines funcionalidades existentes.
Mantén el estilo visual actual del juego y utiliza las mismas tecnologías y estructura de código.
Una vez implementados los cambios, comprueba que funcionan tanto en partidas multijugador como en partidas contra bots.
```

**Resultado:** commit `280e7b4` y despliegue final `43b67f3` (`0.2.6`).

- `TurnIndicator.vue`: región `role="status"` única con «¡ES TU TURNO!»,
  «Turno de [nombre]», estado de bot pensando y partida terminada.
- `PlayerList.vue`: fila activa con halo animado, etiqueta Tu turno/Turno,
  «Pensando…» y chip con el último dado por jugador a partir de
  `state.dice.history`, resaltando el más reciente.
- `Board.vue`: mensaje «X ha sacado un N», banner de turno, props de turno y
  tiradas, sin anuncio duplicado para lectores de pantalla.
- `app.css`: estilos de turno, chips y keyframes; `.board-frame` ajustado al
  tablero con márgenes iguales, centrado y limitado por la altura del viewport.
- Verificado con 101 tests PHP, Pint, PHPStan, `vp check`, `vue-tsc`,
  28 tests a11y, build y prueba E2E con dos humanos y con 1 humano + 3 bots.

---

### 2.16 Despliegue final y corrección del paquete (14–16 dic)

**Prompts operativos:**

- `has podido modificar todo lo de antes?` / `claro`
- `ya esta todo subido?`
- `subelo todo`
- `quiero hacer una dcumentacion de todos los promps importantes q he puesto y generar una documentacion`

**Incidencias y resultado:** la subida a R2 de Wasmer fallaba porque el CLI
corta a los ~300 s y el paquete con dependencias de desarrollo pesaba ~96 MB
(~6 min a ~280 KB/s). Se movió `aws/aws-sdk-php` (61 MB, no usado con
`QUEUE_CONNECTION=sync` y disco local) a `require-dev` para que
`composer install --no-dev` lo omita limpiamente del autoload. Un primer
intento excluyendo solo `vendor/aws` provocó un fatal al requerir
`vendor/aws/aws-sdk-php/src/functions.php`; se corrigió en el siguiente
despliegue. Commits `310ef8a`, `60966a7` y `43b67f3`; versión `0.2.6` activa
en <https://parchis-online.wasmer.app> sirviendo los assets nuevos
(`app-BYsZ25oX.css`, `app-C47ONclZ.js`) con `TurnIndicator` incluido.

---

### 2.17 Consulta sobre juego hyper-casual de mapa compartido (16 dic)

**Prompt:**

```text
Volem crear un joc molt bàsic dels de l'estil hyper-casual games on diversos jugadors comparteixen mapa per aconseguir un objectiu. Un dels exemples que en els últims anys s'ha posat de moda és Among Us.

Les regles serien les següents:

El joc ha de permetre més d'un jugador. Això et pot portar a necessitar un login (o no). També hauràs de pensar una espècie de sala d'espera pels jugadors, o si hi ha algú que té el rol de master i inicia la partida.
El joc ha de generar un tauler aleatori on els diferents jugadors apareixen en algun punt i han d'aconseguir un objectiu. Per exemple: en un mapa gegant en 2D els jugadors han d'aparèixer en diferents punts i guanya el primer que reculli 15 monedes d'or de les 50 que hi ha repartides per tot el mapa.
Aquest és un joc per més d'un jugador. Voldrem que cada jugador jugui des de la seva màquina, per tant, haurem de buscar algun protocol de comunicació asíncron.

Has de tenir alguna mena d'endpoint que gestioni una partida i retorni als jugadors el resultat de qui ha guanyat.

A més del bon funcionament del joc es valorarà l'estètica, usabilitat i accessibilitat.


cumple todas estas reglas?
```

**Aclaración del usuario:** `no quiero q cambies nada del promt anterior solo quiero q me respondas si el proyecto cumple las reglas`

**Resultado:** solo evaluación, **sin cambios de código**. El proyecto cumple
multijugador, login opcional, sala de espera con host, comunicación asíncrona
(HTTP + WebSocket + polling), endpoint de resultado y accesibilidad; **no**
cumple literalmente el tablero aleatorio con puntos de aparición ni el
objetivo de recoger 15 monedas de 50, porque es un Parchís clásico de tablero
fijo. Se indicó que la arquitectura (salas, turnos, tiempo real, resultado y
autenticación opcional) sería reutilizable para ese nuevo juego.

---

## 3. Decisiones de diseño consolidadas

- **Tablero único clásico:** rejilla 19×19, cruz de 4 brazos 3×8, centro 3×3,
  68 casillas, recorrido antihorario, casas 8×8, marco de madera. Alcance 2–4
  jugadores; brazos y colores sin jugador se dibujan igual.
- **Fuente única de geometría:** `BoardFactory::forArms(4, $colors)` genera
  todo el JSON; el frontend solo pinta. Sin recorrido duplicado.
- **Servidor autoritativo:** dado, legalidad, capturas, efectos y ganador se
  resuelven en el servidor; el cliente envía `roll`, `move` o `choice` por
  HTTP POST y pinta snapshots.
- **Salas y bots:** código corto, host inicia, asientos libres completados por
  bots (1+3, 2+2, 3+1, 4+0); los bots juegan tras cada acción humana en cadena.
- **Reglas clásicas:** salida con 5, 6 da turno extra, tercer 6 pierde turno,
  captura solo al caer en casilla no segura, 12 seguras, pasillo sin tirada
  exacta, meta con tirada exacta, sin barreras ni bonus; victoria antes que
  turno extra.
- **Casillas especiales opcionales:** reparto aleatorio por partida, toggle al
  crear sala, congelado en `board_config.specialCells`, efectos solo al caer.
- **Autenticación opcional:** invitados con token de sala; cuentas con sesión
  `web`, perfil, estadísticas e historial calculados desde `players.user_id`.
- **Tiempo real resistente:** eventos con snapshot mutable y sin el tablero
  inmutable (límite 10 KB), `afterCommit`, bloqueo por transacción + caché,
  sondeo cada 5 s como respaldo y `version` para descartar eventos obsoletos.
- **Dirección visual:** plano moderno accesible, SVG parametrizado, claro/
  oscuro, movimiento reducido, sonido Web Audio opcional, regiones vivas y
  pruebas axe.

## 4. Mapa de commits por hito

| Hito                               | Commits principales                                   |
| ---------------------------------- | ----------------------------------------------------- |
| Preparación de despliegue inicial  | `1dd77b3`, `47e49b1`, `5cd133d`                       |
| Salas, tablero inicial y fases 1–3 | `0257f5e`, `46be87d`, `d69adaf`, `bf67466`            |
| CI/CD y tablero clásico            | `10146e5`, `76ed74c`, `8b865be`                       |
| Correcciones de tablero y sync     | `ca086b2`, `7b1af8b`, `e844b4e`, `d3a8a06`, `6b1b05b` |
| Pasillo final                      | `792f686`                                             |
| Bots                               | `25cd6d8`                                             |
| Casillas especiales                | `5c15479`                                             |
| Autenticación opcional             | `8da4f2f`                                             |
| Turno, tiradas y proporciones      | `280e7b4`                                             |
| Despliegue final y empaquetado     | `c7bc1ec`, `310ef8a`, `60966a7`, `43b67f3`            |

## 5. Estado verificado al cerrar esta documentación

- Rama `wasmer` sincronizada con `origin/wasmer` en `43b67f3`.
- Producción activa: versión `0.2.6` en
  <https://parchis-online.wasmer.app> (HTTP 200, assets nuevos).
- Comprobaciones locales en verde: 101 tests PHP (776 aserciones), Pint,
  PHPStan, `vp check`, `vue-tsc`, 28 tests de accesibilidad y build de Vite.
- Prueba E2E real: sincronización de turno y `state.dice.history` con dos
  humanos y con 1 humano + 3 bots.

## 6. Notas de extracción y privacidad

- Los prompts se extrajeron de la base de datos local de OpenCode
  (`opencode.db`) para las sesiones con directorio `C:/Users/gabri/Dev3`.
- Se excluyeron los mensajes internos de subagentes y las respuestas
  automáticas del asistente.
- Se consolidaron los reenvíos duplicados de los días 10, 11 y 14 de diciembre
  y se omitieron acuses triviales como `vale`, `funciona` o `confirmo`.
- Se redactaron las credenciales de Pusher y cualquier secreto de
  despliegue compartido por chat; no deben reutilizarse valores de sesiones
  antiguas.
