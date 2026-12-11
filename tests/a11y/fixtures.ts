export const colors = [
    { name: 'red', hex: '#c2262b' },
    { name: 'yellow', hex: '#9a5b00' },
    { name: 'blue', hex: '#3451c7' },
    { name: 'green', hex: '#17794d' },
];

export const board: Record<string, unknown> = {
    arms: 4,
    cellsPerArm: 17,
    homeLength: 7,
    geometry: 'cross',
    viewBox: '0 0 800 800',
    center: { x: 400, y: 400 },
    cellSize: 42,
    gridSize: 19,
    occupiedArms: [0, 1],
    safeCells: [0, 7, 12, 17, 24, 29, 34, 41, 46, 51, 58, 63],
    startIndices: [0, 17, 34, 51],
    cells: [
        {
            index: 0,
            arm: 0,
            kind: 'salida',
            safe: true,
            occupied: true,
            label: 5,
            x: 442.11,
            y: 610.53,
            next: 1,
        },
        {
            index: 1,
            arm: 0,
            kind: 'normal',
            safe: false,
            occupied: true,
            label: 6,
            special: 'star',
            x: 442.11,
            y: 568.42,
            next: 2,
        },
        {
            index: 17,
            arm: 1,
            kind: 'salida',
            safe: true,
            occupied: true,
            label: 22,
            x: 610.53,
            y: 357.89,
            next: 18,
        },
    ],
    bases: [
        {
            arm: 0,
            color: 'yellow',
            hex: '#976000',
            occupied: true,
            slots: [
                { x: 553.74, y: 553.74 },
                { x: 667.32, y: 553.74 },
                { x: 553.74, y: 667.32 },
                { x: 667.32, y: 667.32 },
            ],
        },
        {
            arm: 1,
            color: 'blue',
            hex: '#2f4bb8',
            occupied: true,
            slots: [
                { x: 553.74, y: 132.63 },
                { x: 667.32, y: 132.63 },
                { x: 553.74, y: 246.21 },
                { x: 667.32, y: 246.21 },
            ],
        },
    ],
    homes: [
        {
            arm: 0,
            color: 'yellow',
            hex: '#976000',
            occupied: true,
            cells: [
                { x: 400, y: 736.84 },
                { x: 400, y: 694.74 },
                { x: 400, y: 652.63 },
                { x: 400, y: 610.53 },
                { x: 400, y: 568.42 },
                { x: 400, y: 526.32 },
                { x: 400, y: 484.21 },
            ],
            goals: [
                { x: 373.89, y: 414.74 },
                { x: 426.11, y: 414.74 },
                { x: 388.21, y: 442.95 },
                { x: 411.79, y: 442.95 },
            ],
        },
        {
            arm: 1,
            color: 'blue',
            hex: '#2f4bb8',
            occupied: true,
            cells: [
                { x: 736.84, y: 400 },
                { x: 694.74, y: 400 },
                { x: 652.63, y: 400 },
                { x: 610.53, y: 400 },
                { x: 568.42, y: 400 },
                { x: 526.32, y: 400 },
                { x: 484.21, y: 400 },
            ],
            goals: [
                { x: 414.74, y: 373.89 },
                { x: 414.74, y: 426.11 },
                { x: 442.95, y: 388.21 },
                { x: 442.95, y: 411.79 },
            ],
        },
    ],
    armsDetail: [
        {
            index: 0,
            angle: 90,
            color: 'yellow',
            hex: '#976000',
            occupied: true,
            salidaIndex: 0,
            base: { x: 610.53, y: 610.53 },
            entrance: { x: 400, y: 778.95 },
        },
        {
            index: 1,
            angle: 0,
            color: 'blue',
            hex: '#2f4bb8',
            occupied: true,
            salidaIndex: 17,
            base: { x: 610.53, y: 189.47 },
            entrance: { x: 778.95, y: 400 },
        },
    ],
};

const players = [
    {
        id: 1,
        nickname: 'Marta',
        color: 'yellow',
        seat: 0,
        isHost: true,
        isYou: true,
        isConnected: true,
    },
    {
        id: 2,
        nickname: 'Lucas',
        color: 'blue',
        seat: 1,
        isHost: false,
        isYou: false,
        isConnected: true,
    },
];

export const room: Record<string, unknown> = {
    code: 'K7P2',
    status: 'waiting',
    players,
    playerCount: 2,
    maxPlayers: 4,
    minPlayers: 2,
    hostPlayerId: 1,
    currentPlayerId: 1,
    canStart: true,
    arms: 4,
    board,
    specialTilesEnabled: true,
};

const pieces = {
    p1: { id: 'p1', playerId: 1, seat: 0, slot: 0, progress: null },
    p2: { id: 'p2', playerId: 1, seat: 0, slot: 1, progress: 0 },
    p3: { id: 'p3', playerId: 1, seat: 0, slot: 2, progress: 14 },
    p4: { id: 'p4', playerId: 1, seat: 0, slot: 3, progress: 75 },
    p5: { id: 'p5', playerId: 2, seat: 1, slot: 0, progress: null },
    p6: { id: 'p6', playerId: 2, seat: 1, slot: 1, progress: null },
    p7: { id: 'p7', playerId: 2, seat: 1, slot: 2, progress: null },
    p8: { id: 'p8', playerId: 2, seat: 1, slot: 3, progress: null },
};

export const snapshot: Record<string, unknown> = {
    gameId: 12,
    code: 'K7P2',
    status: 'in_progress',
    arms: 4,
    board,
    players,
    youPlayerId: 1,
    currentPlayerId: 1,
    pendingRoll: 5,
    legalMoves: ['p2'],
    version: 7,
    result: null,
    specialTilesEnabled: true,
    state: {
        players: {
            1: {
                id: 1,
                nickname: 'Marta',
                color: 'yellow',
                seat: 0,
                isConnected: true,
            },
            2: {
                id: 2,
                nickname: 'Lucas',
                color: 'blue',
                seat: 1,
                isConnected: true,
            },
        },
        pieces,
        turnOrder: [1, 2],
        currentTurnIndex: 0,
        currentPlayerId: 1,
        consecutiveSixes: 0,
        pendingRoll: 5,
        legalMoves: ['p2'],
        dice: { last: 5, history: [{ playerId: 1, value: 5, turn: 1 }] },
        turns: 1,
        totalRolls: 1,
        captures: {},
        status: 'in_progress',
        winnerPlayerId: null,
        result: null,
    },
};

export const result: Record<string, unknown> = {
    game_code: 'K7P2',
    status: 'finished',
    board_arms: 4,
    winner: { id: 1, nickname: 'Marta', color: 'yellow' },
    ranking: [
        {
            playerId: 1,
            nickname: 'Marta',
            color: 'yellow',
            seat: 0,
            pieces_meta: 4,
            progress_total: 42,
            captures: 3,
        },
        {
            playerId: 2,
            nickname: 'Lucas',
            color: 'blue',
            seat: 1,
            pieces_meta: 2,
            progress_total: 57,
            captures: 1,
        },
    ],
    started_at: '2026-11-20T15:00:00.000000Z',
    finished_at: '2026-11-20T15:15:42.000000Z',
    duration_seconds: 942,
    turns: 61,
    total_rolls: 61,
    total_captures: 4,
    captures_by_player: { 1: 3, 2: 1 },
};

export const history = [
    {
        code: 'K7P2',
        winner: { id: 1, nickname: 'Marta', color: 'yellow' },
        playerCount: 2,
        durationSeconds: 942,
        finishedAt: '2026-11-20T15:15:42.000000Z',
    },
];

export const profile = {
    username: 'marta',
    email: 'marta@example.com',
    memberSince: '2026-11-01T10:00:00.000000Z',
};

export const profileStats = {
    gamesPlayed: 12,
    gamesWon: 5,
    winRate: 42,
};

export const profileHistory = [
    {
        code: 'K7P2',
        won: true,
        playerCount: 2,
        durationSeconds: 942,
        finishedAt: '2026-11-20T15:15:42.000000Z',
        color: 'yellow',
    },
    {
        code: 'M4Q1',
        won: false,
        playerCount: 4,
        durationSeconds: 1500,
        finishedAt: '2026-11-19T18:00:00.000000Z',
        color: 'blue',
    },
];
