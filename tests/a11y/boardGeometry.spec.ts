import { describe, expect, it } from 'vitest';
import { boardFrame, parseViewBox } from '@/lib/boardGeometry';

describe('marco del tablero', () => {
    it('envuelve toda el área de juego con el fieltro y la madera', () => {
        const content = parseViewBox('0 0 800 800');
        const frame = boardFrame('0 0 800 800', 42);
        const felt = frame.layers.find((layer) => layer.key === 'layer-0.78');

        expect(felt).toBeDefined();
        expect(felt!.x).toBeLessThanOrEqual(content.x);
        expect(felt!.y).toBeLessThanOrEqual(content.y);
        expect(felt!.x + felt!.width).toBeGreaterThanOrEqual(
            content.x + content.width,
        );
        expect(felt!.y + felt!.height).toBeGreaterThanOrEqual(
            content.y + content.height,
        );

        // El marco añade margen por los cuatro lados, sin recortar la rejilla.
        const [minX, minY, width, height] = frame.viewBox
            .split(' ')
            .map(Number);

        expect(minX).toBeLessThan(content.x);
        expect(minY).toBeLessThan(content.y);
        expect(width).toBeGreaterThan(content.width);
        expect(height).toBeGreaterThan(content.height);
        expect(width).toBe(height);
    });

    it('mantiene la rejilla centrada aunque cambie el tamaño de las casillas', () => {
        for (const cellSize of [12, 20, 32, 42, 64]) {
            const frame = boardFrame('0 0 800 800', cellSize);
            const [minX, minY, width] = frame.viewBox.split(' ').map(Number);

            expect(minX).toBeCloseTo(minY, 5);
            expect(minX + width / 2).toBeCloseTo(400, 5);
        }
    });
});
