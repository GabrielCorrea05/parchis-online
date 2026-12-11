export type ColorOption = {
    name: string;
    hex: string;
};

export type SpecialTileType =
    | 'star'
    | 'surprise'
    | 'turbo'
    | 'trap'
    | 'shield'
    | 'attack';

export type BoardSpecialCell = {
    index: number;
    type: SpecialTileType;
};

export type RoomPlayer = {
    id: number;
    nickname: string;
    color: string;
    seat: number;
    isHost: boolean;
    isConnected: boolean;
    isYou: boolean;
    /** Los bots rellenan los asientos libres y juegan solos. */
    isBot?: boolean;
};

export type BoardCell = {
    index: number;
    arm: number;
    kind: 'salida' | 'normal';
    safe: boolean;
    occupied: boolean;
    /** Numeración clásica del parchís (5, 22, 39, 56 en las salidas). */
    label?: number;
    /** Casilla especial opcional repartida al azar en cada partida. */
    special?: SpecialTileType | null;
    x: number;
    y: number;
};

export type BoardArm = {
    index: number;
    angle: number;
    color: string;
    hex: string;
    occupied: boolean;
    salidaIndex: number;
    base: { x: number; y: number };
    entrance: { x: number; y: number };
};

export type BoardConfig = {
    arms: number;
    cellsPerArm: number;
    homeLength: number;
    geometry: string;
    viewBox: string;
    center: { x: number; y: number };
    cellSize: number;
    palette: Record<string, string>;
    armsDetail: BoardArm[];
    cells: BoardCell[];
    occupiedArms: number[];
    safeCells: number[];
    /** Índice interno de la salida de cada brazo (0, 17, 34, 51). */
    startIndices?: number[];
    /** Offset de la casilla de entrada al pasillo dentro del brazo anterior. */
    entryOffset?: number;
    /** Reparto congelado de casillas especiales (solo si la mecánica está activa). */
    specialCells?: BoardSpecialCell[];
};

export type Room = {
    code: string;
    status: 'waiting' | 'in_progress' | 'finished';
    arms: number | null;
    board: BoardConfig;
    players: RoomPlayer[];
    hostPlayerId: number | null;
    playerCount: number;
    minPlayers: number;
    maxPlayers: number;
    currentPlayerId: number | null;
    canStart: boolean;
    specialTilesEnabled: boolean;
};
