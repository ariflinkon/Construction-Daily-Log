/** What is drawn on a copy of a photo. Places are parts of its width and height, so they fit any size. */
export interface Shape {
    tool: 'arrow' | 'circle' | 'pen' | 'text';
    color: string;
    points: [number, number][];
    text?: string;
}

export const COLORS = ['#e02020', '#ffd400', '#1677ff', '#ffffff'];

export function draw(pen: CanvasRenderingContext2D, shapes: Shape[], width: number, height: number): void {
    const line = Math.max(3, width / 220);
    pen.lineCap = pen.lineJoin = 'round';
    for (const shape of shapes) {
        const at = shape.points.map(([x, y]) => [x * width, y * height] as const);
        const [[x1, y1], [x2, y2]] = [at[0], at[at.length - 1]];
        const paths: Path2D[] = [];
        if (shape.tool === 'text') {
            const size = Math.max(16, width / 28);
            pen.font = `700 ${size}px 'Noto Sans Bengali Variable', sans-serif`;
            pen.textBaseline = 'middle';
            pen.lineWidth = size / 5;
            pen.strokeStyle = shape.color === '#ffffff' || shape.color === '#ffd400' ? '#000000' : '#ffffff';
            pen.strokeText(shape.text ?? '', x1, y1);
            pen.fillStyle = shape.color;
            pen.fillText(shape.text ?? '', x1, y1);
            continue;
        }
        const path = new Path2D();
        if (shape.tool === 'pen') {
            at.forEach(([x, y], n) => (n === 0 ? path.moveTo(x, y) : path.lineTo(x, y)));
        } else if (shape.tool === 'circle') {
            path.ellipse((x1 + x2) / 2, (y1 + y2) / 2, Math.abs(x2 - x1) / 2, Math.abs(y2 - y1) / 2, 0, 0, Math.PI * 2);
        } else {
            const turn = Math.atan2(y2 - y1, x2 - x1);
            const head = line * 5;
            path.moveTo(x1, y1);
            path.lineTo(x2, y2);
            for (const side of [-0.5, 0.5]) {
                path.moveTo(x2, y2);
                path.lineTo(x2 - head * Math.cos(turn + side), y2 - head * Math.sin(turn + side));
            }
        }
        paths.push(path);
        // A dark edge keeps the line readable on a bright and on a dark photo.
        for (const [color, extra] of [
            ['rgb(0 0 0 / 0.45)', line * 0.8],
            [shape.color, 0],
        ] as const) {
            pen.strokeStyle = color;
            pen.lineWidth = line + extra;
            paths.forEach((one) => pen.stroke(one));
        }
    }
}

/** A point of the pointer inside an element, from 0 to 1. */
export function inside(event: { clientX: number; clientY: number; currentTarget: Element }): [number, number] {
    const box = event.currentTarget.getBoundingClientRect();
    const part = (value: number) => Number(Math.max(0, Math.min(1, value)).toFixed(4));

    return [part((event.clientX - box.left) / box.width), part((event.clientY - box.top) / box.height)];
}
