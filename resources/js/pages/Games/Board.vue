<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { useConnectionStatus, useEcho } from '@laravel/echo-vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useId,
    watch,
} from 'vue';
import AppShell from '@/components/AppShell.vue';
import Dice from '@/components/Dice.vue';
import ParchisBoard from '@/components/ParchisBoard.vue';
import PlayerBadge from '@/components/PlayerBadge.vue';
import PlayerList from '@/components/PlayerList.vue';
import TurnIndicator from '@/components/TurnIndicator.vue';
import {
    GameApiError,
    chooseSpecial,
    getSnapshot,
    movePiece,
    roll,
} from '@/lib/gameApi';
import { configureGameEcho } from '@/lib/echo';
import {
    playerToken,
    rememberPlayerToken,
    TOKEN_HEADER,
} from '@/lib/playerSession';
import { playerLabel } from '@/lib/playerStyle';
import { useSound } from '@/lib/sound';
import type {
    DiceHistoryEntry,
    GameEventPayload,
    GameEventSnapshot,
    GamePiece,
    GameSnapshot,
    LastSpecial,
    SpecialTileType,
} from '@/types';

const props = defineProps<{
    snapshot: GameSnapshot;
    playerToken?: string | null;
}>();

if (props.playerToken) {
    rememberPlayerToken(props.snapshot.code, props.playerToken);
}

configureGameEcho({
    [TOKEN_HEADER]: playerToken(props.snapshot.code) ?? '',
});

const boardSummaryId = useId();
const boardTableId = useId();
const choiceTitleId = useId();

const youId = ref<number | null>(
    props.snapshot.youPlayerId ??
        props.snapshot.players.find((player) => player.isYou)?.id ??
        null,
);

/** El servidor personaliza el snapshot para quien ejecuta la acción; aquí lo re-personalizamos por pestaña. */
function personalise(snapshot: GameSnapshot): GameSnapshot {
    return {
        ...snapshot,
        youPlayerId: youId.value,
        players: snapshot.players.map((player) => ({
            ...player,
            isYou: player.id === youId.value,
        })),
    };
}

const snapshot = ref<GameSnapshot>(personalise(props.snapshot));
const busy = ref(false);
const rolling = ref(false);
const captureFlash = ref(false);
const winning = ref(false);
const error = ref('');
const announcement = ref('');
const specialToast = ref<LastSpecial | null>(null);
const specialSeen = ref<number>(props.snapshot.state.lastSpecial?.id ?? 0);
const log = ref<string[]>([]);
const rollButton = ref<HTMLButtonElement | null>(null);
const legalList = ref<HTMLElement | null>(null);
const connection = useConnectionStatus();
const {
    enabled: soundEnabled,
    toggle: toggleSound,
    playRoll,
    playMove,
    playCapture,
    playWin,
} = useSound();

const version = computed(() => snapshot.value.version);
const pieces = computed<GamePiece[]>(() =>
    Object.values(snapshot.value.state.pieces ?? {}),
);
const legalMoves = computed(
    () => snapshot.value.legalMoves ?? snapshot.value.state.legalMoves ?? [],
);
const ringCells = computed(
    () => snapshot.value.board.arms * snapshot.value.board.cellsPerArm,
);
const goalProgress = computed(
    () => ringCells.value + snapshot.value.board.homeLength,
);
const currentPlayer = computed(
    () =>
        snapshot.value.players.find(
            (player) => player.id === snapshot.value.currentPlayerId,
        ) ?? null,
);
const isMyTurn = computed(() => snapshot.value.currentPlayerId === youId.value);
const pendingChoice = computed(
    () => snapshot.value.state.pendingChoice ?? null,
);
const awaitingChoice = computed(
    () =>
        pendingChoice.value !== null &&
        pendingChoice.value.playerId === youId.value,
);
const canRoll = computed(
    () =>
        isMyTurn.value &&
        snapshot.value.pendingRoll === null &&
        pendingChoice.value === null &&
        !busy.value,
);
const canMove = computed(
    () =>
        isMyTurn.value &&
        snapshot.value.pendingRoll !== null &&
        legalMoves.value.length > 0 &&
        !busy.value,
);
const connected = computed(() => connection.value === 'connected');
const lastRollEntry = computed(() => snapshot.value.state.dice.history.at(-1));
const lastRolls = computed<Record<number, DiceHistoryEntry>>(() => {
    const map: Record<number, DiceHistoryEntry> = {};

    for (const entry of snapshot.value.state.dice.history) {
        map[entry.playerId] = entry;
    }

    return map;
});
const latestRollPlayerId = computed(
    () => lastRollEntry.value?.playerId ?? null,
);
const lastRollerName = computed(() =>
    lastRollEntry.value ? playerName(lastRollEntry.value.playerId) : '',
);
const lastRollText = computed(() =>
    lastRollEntry.value
        ? `${playerName(lastRollEntry.value.playerId)} ha sacado un ${lastRollEntry.value.value}`
        : 'Todavía no ha tirado nadie.',
);
const botThinking = computed(
    () =>
        snapshot.value.status === 'in_progress' &&
        currentPlayer.value?.isBot === true,
);
const diceValue = computed(() => {
    if (rolling.value) {
        return null;
    }

    return (
        snapshot.value.pendingRoll ??
        lastRollEntry.value?.value ??
        snapshot.value.state.dice.last
    );
});
const boardSummary = computed(
    () =>
        `Tablero de ${snapshot.value.board.arms} brazos. Turno de ${playerName(snapshot.value.currentPlayerId)}. ` +
        `Dado: ${snapshot.value.pendingRoll ?? snapshot.value.state.dice.last ?? 'sin tirar'}. ` +
        `Fichas movibles: ${canMove.value ? legalMoves.value.length : 0}. ` +
        (pendingChoice.value
            ? 'Hay un efecto especial pendiente de elegir.'
            : ''),
);

const playerName = (id: number | null | undefined): string =>
    snapshot.value.players.find((player) => player.id === id)?.nickname ?? '—';

/** El motor numera las fichas de 0 a 3; en pantalla se muestran como 1 a 4. */
function pieceNumber(piece: GamePiece): number {
    return Math.max(0, Math.min(3, Math.trunc(piece.slot))) + 1;
}

function pieceLocation(piece: GamePiece): string {
    if (piece.progress === null) {
        return `en casa, hueco ${pieceNumber(piece)}`;
    }
    if (piece.progress >= goalProgress.value) {
        return 'en la meta';
    }
    if (piece.progress >= ringCells.value) {
        return `en la columna de casa, casilla ${piece.progress - ringCells.value + 1}`;
    }
    const start = snapshot.value.board.startIndices?.[piece.seat] ?? 0;
    const index = (start + piece.progress) % ringCells.value;
    const label = snapshot.value.board.cells[index]?.label ?? index + 1;
    return `en el recorrido, casilla ${label}`;
}

/* -------------------------------------------------------------------------
 * Casillas especiales: textos, iconos y elecciones pendientes.
 * ---------------------------------------------------------------------- */

const specialMeta: Record<
    SpecialTileType,
    { label: string; glyph: string; color: string }
> = {
    star: { label: 'Estrella', glyph: '★', color: '#d99400' },
    surprise: { label: 'Sorpresa', glyph: '?', color: '#7c4dff' },
    turbo: { label: 'Turbo', glyph: '⚡', color: '#0284c7' },
    trap: { label: 'Trampa', glyph: '!', color: '#c2262b' },
    shield: { label: 'Escudo', glyph: '⛨', color: '#1d4ed8' },
    attack: { label: 'Ataque', glyph: '⚔', color: '#c2410c' },
};

function metaFor(tile: SpecialTileType | string | undefined) {
    return specialMeta[(tile as SpecialTileType) ?? 'star'] ?? specialMeta.star;
}

type ChoiceOption = { value: string; label: string; hint: string };

const choiceOptions = computed<ChoiceOption[]>(() => {
    const choice = pendingChoice.value;

    if (choice === null) {
        return [];
    }

    if (choice.type === 'surprise') {
        return [
            {
                value: 'forward',
                label: 'Avanzar 3 casillas',
                hint: 'Si te pasaras de la meta, no te mueves.',
            },
            {
                value: 'back',
                label: 'Retroceder 3 casillas',
                hint: 'Puede devolverte a una posición anterior del recorrido.',
            },
        ];
    }

    return choice.options.map((pieceId) => {
        const piece = snapshot.value.state.pieces[pieceId];
        const owner = snapshot.value.players.find(
            (player) => player.id === piece?.playerId,
        );

        return {
            value: pieceId,
            label: piece
                ? `Ficha ${pieceNumber(piece)} de ${owner?.nickname ?? 'rival'}`
                : 'Ficha rival',
            hint: piece ? pieceLocation(piece) : 'objetivo del ataque',
        };
    });
});

const choiceTitle = computed(() => {
    const choice = pendingChoice.value;

    if (choice === null) {
        return '';
    }

    return choice.type === 'surprise'
        ? 'Casilla sorpresa: elige tu movimiento'
        : 'Casilla ataque: elige una ficha rival';
});

const shieldedPlayers = computed(() => {
    const shields = snapshot.value.state.shields ?? {};

    return snapshot.value.players.filter(
        (player) => shields[String(player.id)] === true,
    );
});

function pieceAccessibleLabel(piece: GamePiece): string {
    const owner =
        snapshot.value.players.find((player) => player.id === piece.playerId)
            ?.nickname ?? 'jugador';
    const movable =
        canMove.value && legalMoves.value.includes(piece.id)
            ? 'se puede mover'
            : 'no se puede mover';
    return `Ficha ${pieceNumber(piece)} de ${owner}, ${pieceLocation(piece)}, ${movable}`;
}

const reasonText: Record<string, string> = {
    roll: 'ha tirado el dado',
    move: 'ha movido una ficha',
    third_six: 'ha perdido el turno por tres seises',
    no_legal_move: 'no tenía movimiento legal',
    extra_turn: 'vuelve a tirar por un 6',
    special: 'ha resuelto una casilla especial',
    finish: 'ha terminado la partida',
};

function addLog(message: string): void {
    log.value = [message, ...log.value].slice(0, 12);
}

let announcementParts: string[] = [];
let announcementVersion = -1;
let flushTimer = 0;
let rollTimer = 0;
let specialTimer = 0;

/**
 * Cada efecto especial lleva un id incremental en el snapshot. Así se muestra
 * una sola vez, aunque el evento llegue por WebSocket o por el sondeo de 5 s.
 */
watch(
    () => snapshot.value.state.lastSpecial,
    (value) => {
        if (!value || value.id <= specialSeen.value) {
            return;
        }

        specialSeen.value = value.id;
        specialToast.value = value;
        addLog(value.message);
        window.clearTimeout(specialTimer);
        specialTimer = window.setTimeout(() => {
            specialToast.value = null;
        }, 6000);
    },
);

function showRollAnimation(): void {
    rolling.value = true;
    window.clearTimeout(rollTimer);
    // La cara definitiva la envía el servidor; la animación solo la revela.
    rollTimer = window.setTimeout(() => (rolling.value = false), 560);
}

function queueAnnouncement(versionNumber: number, message: string): void {
    if (versionNumber > announcementVersion) {
        announcementVersion = versionNumber;
        announcementParts = [];
    }
    if (
        versionNumber === announcementVersion &&
        message !== '' &&
        !announcementParts.includes(message)
    ) {
        announcementParts.push(message);
    }
}

function queueReason(versionNumber: number, reason: string): void {
    if (reason === '') {
        return;
    }

    const message = reasonText[reason] ?? reason;
    const redundant =
        (reason === 'roll' &&
            announcementParts.some((part) => part.includes('ha sacado un'))) ||
        (reason === 'move' &&
            announcementParts.some((part) =>
                part.includes('ha movido la ficha'),
            )) ||
        (reason === 'finish' &&
            announcementParts.some((part) =>
                part.startsWith('Partida terminada'),
            ));

    if (!redundant) {
        queueAnnouncement(versionNumber, message);
    }
}

function flushAnnouncement(): void {
    window.clearTimeout(flushTimer);
    flushTimer = window.setTimeout(() => {
        if (announcementParts.length > 0) {
            announcement.value = announcementParts.join(' ');
            announcementParts = [];
        }
    }, 0);
}

function applyIncoming(incoming: GameEventSnapshot, reason = ''): void {
    const previous = snapshot.value;
    // Los eventos de Echo omiten el tablero (inmutable y mayor de 10 KB):
    // conservamos el que ya cargó la página para no romper el dibujo.
    const next: GameSnapshot = {
        ...incoming,
        board: incoming.board ?? previous.board,
    };
    const isNewer = next.version > previous.version;

    if (!isNewer) {
        queueReason(next.version, reason);
        flushAnnouncement();
        return;
    }

    const lastRoll = next.state.dice.history.at(-1);
    if (
        lastRoll &&
        lastRoll.value !== previous.state.dice.history.at(-1)?.value
    ) {
        queueAnnouncement(
            next.version,
            `${playerName(lastRoll.playerId)} ha sacado un ${lastRoll.value}`,
        );
    }
    // El indicador de turno es una región viva propia; no duplicamos el
    // anuncio para lectores de pantalla.
    queueReason(next.version, reason);

    for (const player of next.players) {
        const before = previous.players.find((item) => item.id === player.id);
        if (before && before.isConnected !== player.isConnected) {
            queueAnnouncement(
                next.version,
                player.isConnected
                    ? `${player.nickname} se ha conectado`
                    : `${player.nickname} se ha desconectado`,
            );
        }
    }

    if (next.status === 'finished' && previous.status !== 'finished') {
        const winner = next.players.find(
            (player) => player.id === next.state.winnerPlayerId,
        );
        queueAnnouncement(
            next.version,
            winner
                ? `Partida terminada. Gana ${winner.nickname}`
                : 'Partida terminada',
        );
    }

    snapshot.value = personalise(next);

    if (next.status === 'finished' && !winning.value) {
        winning.value = true;
        playWin();
        window.setTimeout(() => router.visit(`/games/${next.code}`), 1000);
    }

    flushAnnouncement();
}

useEcho<GameEventPayload>(
    `game.${props.snapshot.gameId}`,
    [
        '.GameStartedForGame',
        '.DiceRolled',
        '.PieceMoved',
        '.CaptureOccurred',
        '.TurnAdvanced',
        '.GameStateUpdated',
        '.GameFinished',
    ],
    (payload) => {
        if (!('snapshot' in payload)) {
            return;
        }

        const versionNumber = payload.snapshot.version;
        const reason = 'reason' in payload ? String(payload.reason ?? '') : '';

        queueReason(versionNumber, reason);
        if (reason !== '') {
            addLog(
                `${playerName(payload.snapshot.currentPlayerId)}: ${reasonText[reason] ?? reason}`,
            );
        }

        if ('value' in payload) {
            playRoll();
            showRollAnimation();
            const sixes = payload.consecutiveSixes
                ? ` (${payload.consecutiveSixes}/3 seises)`
                : '';
            queueAnnouncement(
                versionNumber,
                `${playerName(payload.playerId)} ha sacado un ${payload.value}${sixes}`,
            );
            addLog(
                `${playerName(payload.playerId)} ha sacado un ${payload.value}`,
            );
        }

        if ('pieceId' in payload) {
            playMove();
            const piece = Object.values(
                payload.snapshot.state.pieces ?? {},
            ).find((item) => item.id === payload.pieceId);
            queueAnnouncement(
                versionNumber,
                `${playerName(payload.playerId)} ha movido la ficha ${piece ? pieceNumber(piece) : payload.pieceId}`,
            );
            addLog(`${playerName(payload.playerId)} ha movido una ficha`);
        }

        if ('captured' in payload && payload.captured.length > 0) {
            playCapture();
            captureFlash.value = true;
            window.setTimeout(() => (captureFlash.value = false), 700);
            const count = payload.captured.length;
            queueAnnouncement(
                versionNumber,
                `¡Captura! ${count} ${count === 1 ? 'ficha vuelve' : 'fichas vuelven'} a casa`,
            );
            addLog(`Captura: ${count} ficha(s) a casa`);
        }

        applyIncoming(payload.snapshot);
    },
);

async function focusNextAction(): Promise<void> {
    await nextTick();

    if (awaitingChoice.value) {
        document.querySelector<HTMLElement>('[data-special-choice]')?.focus();
        return;
    }

    const target = legalList.value?.querySelector<HTMLElement>(
        '[data-legal-piece-button]',
    );
    if (canMove.value && target) {
        target.focus();
        return;
    }
    if (canRoll.value) {
        rollButton.value?.focus();
    }
}

async function refresh(silent = false): Promise<void> {
    try {
        const incoming = await getSnapshot(props.snapshot.code);
        applyIncoming(incoming);
    } catch (caught) {
        if (silent) {
            return;
        }

        error.value =
            caught instanceof Error
                ? caught.message
                : 'No se pudo actualizar la partida.';
    }
}

async function doRoll(): Promise<void> {
    if (!canRoll.value) {
        return;
    }

    busy.value = true;
    error.value = '';
    showRollAnimation();
    playRoll();

    try {
        applyIncoming(await roll(props.snapshot.code, version.value), 'roll');
        await focusNextAction();
    } catch (caught) {
        if (caught instanceof GameApiError && caught.status === 409) {
            await refresh();
            error.value = '';
            queueAnnouncement(
                version.value,
                'El tablero se había actualizado. Ya está sincronizado.',
            );
            flushAnnouncement();
            return;
        }
        error.value =
            caught instanceof Error
                ? caught.message
                : 'No se pudo tirar el dado.';
    } finally {
        busy.value = false;
    }
}

async function doMove(pieceId: string): Promise<void> {
    if (!canMove.value || !legalMoves.value.includes(pieceId)) {
        return;
    }

    busy.value = true;
    error.value = '';

    try {
        applyIncoming(
            await movePiece(props.snapshot.code, pieceId, version.value),
            'move',
        );
        playMove();
        await focusNextAction();
    } catch (caught) {
        if (caught instanceof GameApiError && caught.status === 409) {
            await refresh();
            error.value = '';
            queueAnnouncement(
                version.value,
                'El tablero se había actualizado. Ya está sincronizado.',
            );
            flushAnnouncement();
            return;
        }
        error.value =
            caught instanceof Error
                ? caught.message
                : 'No se pudo mover la ficha.';
    } finally {
        busy.value = false;
    }
}

async function doChoice(choice: string): Promise<void> {
    if (!awaitingChoice.value || busy.value) {
        return;
    }

    busy.value = true;
    error.value = '';

    try {
        applyIncoming(
            await chooseSpecial(props.snapshot.code, choice, version.value),
            'special',
        );
        playMove();
        await focusNextAction();
    } catch (caught) {
        if (caught instanceof GameApiError && caught.status === 409) {
            await refresh();
            error.value = '';
            queueAnnouncement(
                version.value,
                'El tablero se había actualizado. Ya está sincronizado.',
            );
            flushAnnouncement();
            return;
        }

        error.value =
            caught instanceof Error
                ? caught.message
                : 'No se pudo resolver la casilla especial.';
    } finally {
        busy.value = false;
    }
}

function onGlobalKeydown(event: KeyboardEvent): void {
    if (
        event.key.toLowerCase() !== 'r' ||
        event.ctrlKey ||
        event.altKey ||
        event.metaKey
    ) {
        return;
    }

    const target = event.target as HTMLElement | null;
    if (target?.closest('input, textarea, select, [contenteditable="true"]')) {
        return;
    }

    if (canRoll.value) {
        event.preventDefault();
        void doRoll();
    }
}

watch(connection, (value, previous) => {
    queueAnnouncement(
        version.value,
        value === 'connected'
            ? 'Conexión restablecida'
            : 'Conexión perdida; reconectando…',
    );
    flushAnnouncement();

    if (value === 'connected' && previous !== 'connected') {
        void refresh();
    }
});

/**
 * Respaldo reactivo: si un evento de Echo se pierde (proxy, móvil en segundo
 * plano o WebSocket caído sin reconectar), el snapshot se vuelve a pedir cada
 * pocos segundos. Nunca recarga la página; solo aplica versiones más nuevas.
 */
let snapshotPoll = 0;

function pollSnapshot(): void {
    if (
        document.visibilityState !== 'visible' ||
        busy.value ||
        snapshot.value.status === 'finished'
    ) {
        return;
    }

    void refresh(true);
}

function onVisibilityChange(): void {
    if (document.visibilityState === 'visible') {
        void refresh(true);
    }
}

onMounted(() => {
    window.addEventListener('keydown', onGlobalKeydown);
    document.addEventListener('visibilitychange', onVisibilityChange);
    snapshotPoll = window.setInterval(pollSnapshot, 5000);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onGlobalKeydown);
    document.removeEventListener('visibilitychange', onVisibilityChange);
    window.clearInterval(snapshotPoll);
    window.clearTimeout(flushTimer);
    window.clearTimeout(rollTimer);
    window.clearTimeout(specialTimer);
    announcementParts = [];
});
</script>

<template>
    <AppShell wide :title="`Partida ${snapshot.code}`" eyebrow="Turno en curso">
        <!-- Aviso animado del último efecto especial. -->
        <aside
            v-if="specialToast"
            class="special-toast surface-panel"
            role="status"
            aria-live="polite"
        >
            <span
                class="special-glyph"
                :style="{ background: metaFor(specialToast.tile).color }"
                aria-hidden="true"
            >
                {{ metaFor(specialToast.tile).glyph }}
            </span>
            <div class="min-w-0">
                <p class="text-sm font-bold text-[var(--c-ink)]">
                    Casilla {{ metaFor(specialToast.tile).label }}
                </p>
                <p class="mt-1 text-sm text-[var(--c-muted)]">
                    {{ specialToast.message }}
                </p>
            </div>
            <button
                type="button"
                class="btn btn-ghost ml-auto shrink-0 px-2"
                aria-label="Cerrar aviso de casilla especial"
                @click="specialToast = null"
            >
                ×
            </button>
        </aside>

        <!-- Elección bloqueante de sorpresa o ataque. -->
        <div
            v-if="awaitingChoice && pendingChoice"
            class="special-overlay"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="choiceTitleId"
        >
            <div class="surface-panel special-event w-full max-w-md p-5">
                <div class="flex items-center gap-3">
                    <span
                        class="special-glyph"
                        :style="{
                            background: metaFor(pendingChoice.tile).color,
                        }"
                        aria-hidden="true"
                    >
                        {{ metaFor(pendingChoice.tile).glyph }}
                    </span>
                    <h2
                        :id="choiceTitleId"
                        class="text-lg font-bold text-[var(--c-ink)]"
                    >
                        {{ choiceTitle }}
                    </h2>
                </div>
                <p class="hint mt-2">
                    La partida queda en pausa hasta que elijas una opción.
                </p>
                <div class="mt-4 grid gap-2">
                    <button
                        v-for="option in choiceOptions"
                        :key="option.value"
                        type="button"
                        data-special-choice
                        class="btn btn-secondary w-full justify-start text-left"
                        :disabled="busy"
                        :aria-label="`${option.label}. ${option.hint}`"
                        @click="doChoice(option.value)"
                    >
                        <span class="text-base font-bold">{{
                            option.label
                        }}</span>
                        <span class="hint">{{ option.hint }}</span>
                    </button>
                </div>
                <p v-if="error" class="notice notice--error mt-3" role="alert">
                    {{ error }}
                </p>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="grid min-w-0 gap-4">
                <TurnIndicator
                    :player="currentPlayer"
                    :is-you="isMyTurn"
                    :thinking="botThinking"
                    :finished="snapshot.status === 'finished'"
                />

                <section
                    class="board-frame min-w-0"
                    :class="{
                        'capture-flash': captureFlash,
                        'special-flash': specialToast !== null,
                    }"
                >
                    <h2 class="sr-only">Tablero de la partida</h2>
                    <p :id="boardSummaryId" class="sr-only">
                        {{ boardSummary }}
                    </p>
                    <ParchisBoard
                        :board="snapshot.board"
                        :pieces="pieces"
                        :players="snapshot.players"
                        :legal-moves="canMove ? legalMoves : []"
                        :piece-label="pieceAccessibleLabel"
                        :description-id="boardSummaryId"
                        @move="doMove"
                    />
                </section>

                <details class="surface-card p-4">
                    <summary class="btn btn-ghost w-full justify-start">
                        Ver tablero y fichas en formato texto
                    </summary>
                    <div class="mt-4 overflow-x-auto">
                        <table
                            :id="boardTableId"
                            class="w-full border-collapse text-left text-sm"
                        >
                            <caption class="sr-only">
                                Estado de todas las fichas de la partida
                            </caption>
                            <thead>
                                <tr class="border-b border-[var(--c-line)]">
                                    <th scope="col" class="py-2 pr-3">Ficha</th>
                                    <th scope="col" class="py-2 pr-3">
                                        Jugador
                                    </th>
                                    <th scope="col" class="py-2 pr-3">
                                        Color y forma
                                    </th>
                                    <th scope="col" class="py-2 pr-3">
                                        Posición
                                    </th>
                                    <th scope="col" class="py-2">Movible</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="piece in pieces"
                                    :key="piece.id"
                                    class="border-b border-[var(--c-line)] last:border-0"
                                >
                                    <td class="py-2 pr-3">
                                        {{ pieceNumber(piece) }}
                                    </td>
                                    <td class="py-2 pr-3">
                                        {{
                                            snapshot.players.find(
                                                (player) =>
                                                    player.id ===
                                                    piece.playerId,
                                            )?.nickname
                                        }}
                                    </td>
                                    <td class="py-2 pr-3">
                                        {{
                                            playerLabel(
                                                snapshot.players.find(
                                                    (player) =>
                                                        player.id ===
                                                        piece.playerId,
                                                )?.color ?? 'red',
                                            )
                                        }}
                                    </td>
                                    <td class="py-2 pr-3">
                                        {{ pieceLocation(piece) }}
                                    </td>
                                    <td class="py-2">
                                        {{
                                            canMove &&
                                            legalMoves.includes(piece.id)
                                                ? 'Sí'
                                                : 'No'
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>

            <aside class="space-y-4">
                <div class="surface-card p-4">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="label mb-1">Dado</p>
                            <Dice
                                :value="diceValue"
                                :rolling="rolling"
                                :settled="!rolling && diceValue !== null"
                                :roller="lastRollerName"
                            />
                        </div>
                        <span class="chip">
                            <span
                                class="status-dot"
                                :class="connected ? 'status-dot--online' : ''"
                                aria-hidden="true"
                            />
                            <span class="sr-only">Estado de la conexión: </span>
                            {{ connected ? 'En vivo' : 'Reconectando…' }}
                        </span>
                    </div>

                    <p class="dice-last-roll mt-3">
                        {{ lastRollText }}
                    </p>

                    <div
                        class="turn-banner mt-4"
                        :class="{ 'turn-banner--you': isMyTurn }"
                    >
                        <p
                            class="text-xs font-semibold tracking-wider text-[var(--c-muted)] uppercase"
                        >
                            Turno
                        </p>
                        <p v-if="isMyTurn" class="turn-banner-title mt-1">
                            ¡Es tu turno!
                        </p>
                        <p
                            v-else-if="currentPlayer"
                            class="turn-banner-title mt-1"
                        >
                            Turno de {{ currentPlayer.nickname }}
                        </p>
                        <div
                            v-if="currentPlayer"
                            class="mt-2 flex items-center gap-2"
                        >
                            <PlayerBadge
                                :color="currentPlayer.color"
                                :label="playerLabel(currentPlayer.color)"
                                :size="24"
                            />
                            <span class="text-sm font-bold text-[var(--c-ink)]">
                                {{ currentPlayer.nickname }}
                                <span v-if="currentPlayer.isBot">
                                    · bot
                                    <span
                                        v-if="botThinking"
                                        class="player-thinking"
                                    >
                                        pensando<span
                                            class="thinking-dots"
                                            aria-hidden="true"
                                        >
                                            <span>.</span><span>.</span
                                            ><span>.</span></span
                                        >
                                    </span>
                                </span>
                                <span v-else-if="isMyTurn">· tú</span>
                            </span>
                        </div>
                        <p v-else class="mt-2 text-sm text-[var(--c-muted)]">
                            —
                        </p>
                    </div>

                    <p v-if="snapshot.state.consecutiveSixes" class="hint mt-3">
                        Seises consecutivos:
                        {{ snapshot.state.consecutiveSixes }}/3
                    </p>

                    <div class="mt-4 grid gap-2">
                        <button
                            v-if="isMyTurn"
                            ref="rollButton"
                            type="button"
                            class="btn btn-primary btn-roll w-full"
                            :disabled="!canRoll"
                            @click="doRoll"
                        >
                            <span
                                v-if="busy"
                                class="spinner"
                                aria-hidden="true"
                            />
                            {{ busy ? 'Procesando…' : 'Tirar dado' }}
                        </button>

                        <p v-if="awaitingChoice" class="hint">
                            Elige una opción en la ventana de la casilla
                            especial para continuar.
                        </p>
                        <p
                            v-else-if="
                                pendingChoice !== null && !awaitingChoice
                            "
                            class="hint"
                        >
                            Esperando la elección de la casilla especial de
                            {{ playerName(pendingChoice.playerId) }}…
                        </p>
                        <p
                            v-else-if="
                                isMyTurn &&
                                snapshot.pendingRoll !== null &&
                                legalMoves.length === 0
                            "
                            class="hint"
                        >
                            No hay movimientos legales; el turno pasará
                            automáticamente.
                        </p>
                        <p
                            v-else-if="
                                isMyTurn && snapshot.pendingRoll !== null
                            "
                            class="hint"
                        >
                            Elige una ficha resaltada en el tablero.
                        </p>
                        <p v-else-if="!isMyTurn" class="hint">
                            Esperando el turno de
                            {{ playerName(snapshot.currentPlayerId) }}…
                        </p>
                        <p v-if="isMyTurn" class="hint">
                            Atajo: pulsa <kbd class="font-bold">R</kbd> para
                            tirar. En el tablero usa Tab o flechas y luego Intro
                            o Espacio.
                        </p>
                    </div>

                    <p
                        v-if="error"
                        class="notice notice--error mt-3"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <p
                        class="notice mt-3"
                        :class="{ 'sr-only': announcement === '' }"
                        role="status"
                        aria-live="polite"
                        aria-atomic="true"
                    >
                        {{ announcement }}
                    </p>
                </div>

                <section
                    v-if="canMove"
                    ref="legalList"
                    class="surface-card p-4"
                >
                    <h2 class="mb-3 text-sm font-bold text-[var(--c-ink)]">
                        Tus fichas legales
                    </h2>
                    <div class="grid gap-2">
                        <button
                            v-for="piece in pieces.filter((item) =>
                                legalMoves.includes(item.id),
                            )"
                            :key="piece.id"
                            type="button"
                            data-legal-piece-button
                            class="btn btn-secondary w-full justify-start"
                            :disabled="busy"
                            :aria-label="pieceAccessibleLabel(piece)"
                            @click="doMove(piece.id)"
                        >
                            <PlayerBadge
                                :color="
                                    snapshot.players.find(
                                        (p) => p.id === piece.playerId,
                                    )?.color ?? 'red'
                                "
                                :label="
                                    playerLabel(
                                        snapshot.players.find(
                                            (p) => p.id === piece.playerId,
                                        )?.color ?? 'red',
                                    )
                                "
                                :size="20"
                            />
                            Ficha {{ pieceNumber(piece) }}
                            <span class="hint">
                                {{
                                    piece.progress === null
                                        ? 'en casa'
                                        : `paso ${piece.progress}`
                                }}
                            </span>
                        </button>
                    </div>
                </section>

                <section class="surface-card p-4">
                    <h2 class="mb-3 text-sm font-bold text-[var(--c-ink)]">
                        Jugadores
                    </h2>
                    <PlayerList
                        :players="snapshot.players"
                        :current-player-id="snapshot.currentPlayerId"
                        :you-player-id="youId"
                        :thinking-player-id="
                            botThinking ? snapshot.currentPlayerId : null
                        "
                        :last-rolls="lastRolls"
                        :latest-roll-player-id="latestRollPlayerId"
                    />

                    <p
                        v-if="shieldedPlayers.length > 0"
                        class="chip mt-3"
                        role="status"
                    >
                        <span aria-hidden="true">⛨</span>
                        Escudo activo:
                        {{
                            shieldedPlayers
                                .map((player) => player.nickname)
                                .join(', ')
                        }}
                    </p>
                </section>

                <section
                    v-if="(snapshot.board.specialCells?.length ?? 0) > 0"
                    class="surface-card p-4"
                >
                    <h2 class="mb-2 text-sm font-bold text-[var(--c-ink)]">
                        Casillas especiales
                    </h2>
                    <p class="hint">
                        Se activan solo al caer. Este reparto es aleatorio y
                        cambia en cada partida.
                    </p>
                    <ul class="mt-2 grid gap-1 text-xs text-[var(--c-muted)]">
                        <li>★ Estrella: recompensa aleatoria.</li>
                        <li>? Sorpresa: elegir avanzar o retroceder 3.</li>
                        <li>⚡ Turbo: tirada adicional.</li>
                        <li>! Trampa: retrocede lo tirado.</li>
                        <li>⛨ Escudo: bloquea un ataque.</li>
                        <li>⚔ Ataque: una ficha rival retrocede 3.</li>
                    </ul>
                </section>

                <section class="surface-card p-4">
                    <h2 class="mb-3 text-sm font-bold text-[var(--c-ink)]">
                        Últimos movimientos
                    </h2>
                    <div class="event-log">
                        <p v-if="log.length === 0" class="hint">
                            Todavía no hay movimientos.
                        </p>
                        <ol v-else class="space-y-0.5">
                            <li
                                v-for="(item, index) in log"
                                :key="index"
                                class="py-0.5"
                            >
                                {{ item }}
                            </li>
                        </ol>
                    </div>
                    <button
                        type="button"
                        class="btn btn-ghost mt-3 w-full"
                        @click="toggleSound"
                    >
                        Sonido {{ soundEnabled ? 'activado' : 'desactivado' }}
                    </button>
                </section>
            </aside>
        </div>
    </AppShell>
</template>
