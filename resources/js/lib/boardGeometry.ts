import type { Point } from '@/types';

/** Área de juego declarada por `BoardFactory` (la rejilla 19×19). */
export type BoardViewBox = {
    x: number;
    y: number;
    width: number;
    height: number;
};

export type BoardFrameLayer = {
    key: string;
    x: number;
    y: number;
    width: number;
    height: number;
    rx: number;
    fill: string;
    stroke?: string;
    strokeWidth?: number;
};

export type BoardFrame = {
    viewBox: string;
    layers: BoardFrameLayer[];
    accent: {
        x: number;
        y: number;
        width: number;
        height: number;
        rx: number;
    };
    corners: Point[];
    cornerRadius: number;
};

/**
 * Lee el `viewBox` del tablero. Si falta o no es válido, usa la rejilla
 * clásica de 19×19 a 42 unidades por casilla.
 */
export function parseViewBox(value: string | null | undefined): BoardViewBox {
    const parts = (value ?? '')
        .trim()
        .split(/[\s,]+/)
        .map((part) => Number(part));

    if (
        parts.length === 4 &&
        parts.every((part) => Number.isFinite(part)) &&
        parts[2] > 0 &&
        parts[3] > 0
    ) {
        return {
            x: parts[0],
            y: parts[1],
            width: parts[2],
            height: parts[3],
        };
    }

    return { x: 0, y: 0, width: 800, height: 800 };
}

/**
 * Construye el marco de madera y el fieltro **alrededor** del área de juego.
 *
 * Las casillas se dibujan dentro del `viewBox` del tablero; el marco se añade
 * por fuera para que ninguna casilla sobresalga. Al calcularlo a partir del
 * `viewBox`, el SVG sigue siendo cuadrado y todo escala junto al cambiar de
 * tamaño (responsive): las posiciones y proporciones del recorrido no cambian.
 */
export function boardFrame(
    viewBox: string | null | undefined,
    cellSize: number,
): BoardFrame {
    const content = parseViewBox(viewBox);
    const pad = Math.max(cellSize * 1.1, 30);
    const outerWidth = content.width + pad * 2;
    const outerHeight = content.height + pad * 2;
    const size = Math.max(outerWidth, outerHeight);
    const offsetX = content.x - pad - (size - outerWidth) / 2;
    const offsetY = content.y - pad - (size - outerHeight) / 2;

    const layer = (
        insetRatio: number,
        fill: string,
        stroke?: string,
        strokeWidth?: number,
    ): BoardFrameLayer => {
        const inset = pad * insetRatio;
        const width = size - inset * 2;

        return {
            key: `layer-${insetRatio}`,
            x: offsetX + inset,
            y: offsetY + inset,
            width,
            height: width,
            rx: Math.max(6, width * 0.042),
            fill,
            stroke,
            strokeWidth,
        };
    };

    const layers = [
        layer(0.04, 'var(--board-frame-dark)'),
        layer(0.28, 'var(--board-frame-light)'),
        layer(0.52, 'var(--board-bg)'),
        layer(0.78, 'var(--board-felt)', 'var(--board-frame-dark)', 2),
    ];

    const accentInset = pad * 0.68;
    const accentSize = size - accentInset * 2;
    const cornerInset = pad * 0.5;

    return {
        viewBox: `${offsetX.toFixed(2)} ${offsetY.toFixed(2)} ${size.toFixed(2)} ${size.toFixed(2)}`,
        layers,
        accent: {
            x: offsetX + accentInset,
            y: offsetY + accentInset,
            width: accentSize,
            height: accentSize,
            rx: Math.max(6, accentSize * 0.042),
        },
        corners: [
            { x: offsetX + cornerInset, y: offsetY + cornerInset },
            { x: offsetX + size - cornerInset, y: offsetY + cornerInset },
            { x: offsetX + cornerInset, y: offsetY + size - cornerInset },
            {
                x: offsetX + size - cornerInset,
                y: offsetY + size - cornerInset,
            },
        ],
        cornerRadius: Math.max(4, pad * 0.16),
    };
}
