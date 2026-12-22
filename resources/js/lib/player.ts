import { useCallback, useEffect, useRef, useState } from 'react';
import { to } from '@/lib/path';

/** Plays a stretch of a voice note, so a person can hear what a line was made from. */
export function usePlayer() {
    const sound = useRef<HTMLAudioElement | null>(null);
    const end = useRef(Infinity);
    const [playing, setPlaying] = useState<string | null>(null);
    const [failed, setFailed] = useState(false);
    const stop = useCallback(() => {
        sound.current?.pause();
        setPlaying(null);
    }, []);

    const play = useCallback(
        async (key: string, voice: string, from: number, until: number | null) => {
            const audio = (sound.current ??= new Audio());
            const address = to(`/api/v1/voice-notes/${voice}/file`);
            // A little earlier and later than the words, so none is cut off.
            end.current = until === null ? Infinity : until / 1000 + 0.4;
            audio.ontimeupdate = () => audio.currentTime >= end.current && stop();
            audio.onended = () => setPlaying(null);
            setPlaying(key);
            setFailed(false);
            try {
                if (audio.getAttribute('src') !== address) {
                    audio.src = address;
                }
                if (audio.readyState < 1) {
                    await new Promise((resolve, reject) => {
                        audio.onloadedmetadata = resolve;
                        audio.onerror = reject;
                    });
                }
                audio.currentTime = Math.max(0, from / 1000 - 0.3);
                await audio.play();
            } catch (error) {
                // Pressing stop while it loads is not a failure.
                if (!(error instanceof DOMException && error.name === 'AbortError')) {
                    setFailed(true);
                    setPlaying(null);
                    audio.removeAttribute('src');
                }
            }
        },
        [stop],
    );

    useEffect(() => () => sound.current?.pause(), []);

    return { playing, failed, play, stop };
}

export type Player = ReturnType<typeof usePlayer>;
