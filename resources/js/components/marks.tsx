import { Circle, MoveUpRight, Pencil, Type, Undo2 } from 'lucide-react';
import { type PointerEvent, useEffect, useRef, useState } from 'react';
import { photoFile } from '@/components/media';
import { Button, Notice, Waiting } from '@/components/ui';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { COLORS, draw, inside, type Shape } from '@/lib/marks';
import type { Photo } from '@/types';

const TOOLS = [
    { tool: 'arrow', icon: MoveUpRight },
    { tool: 'circle', icon: Circle },
    { tool: 'pen', icon: Pencil },
    { tool: 'text', icon: Type },
] as const;
const WIDEST = 1920;

/** Arrows, circles and words on a photo. They are kept on a copy; the photo itself never changes. */
export function Markup({ photo, onDone }: { photo: Photo; onDone: (photo: Photo | null) => void }) {
    const { t } = useText();
    const canvas = useRef<HTMLCanvasElement>(null);
    const [image, setImage] = useState<HTMLImageElement | null>(null);
    const [shapes, setShapes] = useState<Shape[]>([]);
    const [now, setNow] = useState<Shape | null>(null);
    const [tool, setTool] = useState<Shape['tool']>('arrow');
    const [color, setColor] = useState(COLORS[0]);
    const [words, setWords] = useState('');
    const { act, busy, problem } = useAct();

    useEffect(() => {
        let gone = false;
        const file = new Image();
        file.onload = () => !gone && setImage(file);
        file.src = photoFile(photo);
        if (photo.marked) {
            void api<{ shapes: Shape[] }>('GET', `photos/${photo.id}/marks`).then(
                (answer) => !gone && setShapes(answer.shapes),
                () => undefined,
            );
        }

        return () => {
            gone = true;
        };
    }, [photo]);
    useEffect(() => {
        const sheet = canvas.current;
        if (image && sheet) {
            const part = Math.min(1, WIDEST / image.naturalWidth);
            sheet.width = Math.round(image.naturalWidth * part);
            sheet.height = Math.round(image.naturalHeight * part);
            const pen = sheet.getContext('2d')!;
            pen.drawImage(image, 0, 0, sheet.width, sheet.height);
            draw(pen, now ? [...shapes, now] : shapes, sheet.width, sheet.height);
        }
    }, [image, shapes, now]);

    const down = (event: PointerEvent<HTMLCanvasElement>) => {
        const at = inside(event);
        if (tool === 'text') {
            if (words.trim() !== '') {
                setShapes((old) => [...old, { tool, color, points: [at], text: words.trim().slice(0, 80) }]);
            }

            return;
        }
        event.currentTarget.setPointerCapture(event.pointerId);
        setNow({ tool, color, points: [at, at] });
    };
    const move = (event: PointerEvent<HTMLCanvasElement>) => {
        if (now) {
            const at = inside(event);
            setNow({ ...now, points: now.tool === 'pen' ? [...now.points, at].slice(-600) : [now.points[0], at] });
        }
    };
    const up = () => {
        if (now) {
            const [first, last] = [now.points[0], now.points[now.points.length - 1]];
            // A mere touch draws nothing.
            if (now.tool === 'pen' || Math.hypot(first[0] - last[0], first[1] - last[1]) > 0.01) {
                setShapes((old) => [...old, now]);
            }
            setNow(null);
        }
    };
    const save = () =>
        canvas.current!.toBlob(
            (blob) => {
                if (blob) {
                    const body = new FormData();
                    body.append('file', new File([blob], 'marks.jpg', { type: 'image/jpeg' }));
                    body.append('shapes', JSON.stringify(shapes));
                    void act('save', () => api<Photo>('POST', `photos/${photo.id}/marks`, { body })).then(
                        (answer) => answer && onDone(answer),
                    );
                }
            },
            'image/jpeg',
            0.88,
        );

    return (
        <div className="grid gap-3">
            <div className="flex flex-wrap items-center gap-1.5">
                {TOOLS.map(({ tool: name, icon: Icon }) => (
                    <Button
                        key={name}
                        look={tool === name ? 'main' : 'plain'}
                        className="px-3"
                        aria-pressed={tool === name}
                        aria-label={t(`marks.${name}`)}
                        onClick={() => setTool(name)}
                    >
                        <Icon className="size-5" aria-hidden />
                    </Button>
                ))}
                <span role="radiogroup" aria-label={t('marks.color')} className="ml-1 flex gap-1">
                    {COLORS.map((one, n) => (
                        <button
                            key={one}
                            type="button"
                            role="radio"
                            aria-checked={color === one}
                            aria-label={t(`marks.color_${n + 1}` as 'marks.color_1')}
                            onClick={() => setColor(one)}
                            className="grid size-11 place-items-center rounded-full aria-checked:bg-sunk"
                        >
                            <i aria-hidden className="size-6 rounded-full border border-edge" style={{ background: one }} />
                        </button>
                    ))}
                </span>
                <Button look="quiet" disabled={shapes.length === 0} onClick={() => setShapes((old) => old.slice(0, -1))}>
                    <Undo2 className="size-5" aria-hidden />
                    {t('marks.undo')}
                </Button>
            </div>
            {tool === 'text' && (
                <label>
                    <span className="mb-1 block font-medium">{t('marks.words')}</span>
                    <input className="field" maxLength={80} value={words} onChange={(event) => setWords(event.target.value)} />
                </label>
            )}
            {!image && <Waiting>{t('common.loading')}</Waiting>}
            <canvas
                ref={canvas}
                aria-label={t('marks.sheet')}
                className={`w-full touch-none rounded-xl ${image ? '' : 'hidden'}`}
                onPointerDown={down}
                onPointerMove={move}
                onPointerUp={up}
                onPointerCancel={() => setNow(null)}
            />
            <p className="text-sm text-soft">{t('marks.note')}</p>
            {problem && <Notice tone="stop">{problem}</Notice>}
            <div className="flex flex-wrap gap-2">
                <Button disabled={busy !== null || shapes.length === 0} onClick={save}>
                    {t(busy ? 'common.saving' : 'common.save')}
                </Button>
                <Button look="plain" onClick={() => onDone(null)}>
                    {t('common.cancel')}
                </Button>
                {photo.marked && (
                    <Button
                        look="danger"
                        disabled={busy !== null}
                        onClick={() =>
                            void act('drop', () => api<Photo>('DELETE', `photos/${photo.id}/marks`)).then(
                                (answer) => answer && onDone(answer),
                            )
                        }
                    >
                        {t('marks.remove')}
                    </Button>
                )}
            </div>
        </div>
    );
}
