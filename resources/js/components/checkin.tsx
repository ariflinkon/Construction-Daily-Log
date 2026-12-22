import { usePage } from '@inertiajs/react';
import { MapPin } from 'lucide-react';
import { useState } from 'react';
import { Button, Section } from '@/components/ui';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { today, useText } from '@/lib/i18n';
import { query, type Rec, type RecordLine, useLoad } from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

/** The place of the phone. Null when the person says no or the phone does not know. */
function place(): Promise<{ latitude: number; longitude: number; accuracy: number } | null> {
    return new Promise((resolve) =>
        navigator.geolocation
            ? navigator.geolocation.getCurrentPosition(
                  ({ coords }) =>
                      resolve({
                          latitude: Number(coords.latitude.toFixed(6)),
                          longitude: Number(coords.longitude.toFixed(6)),
                          accuracy: Math.round(coords.accuracy),
                      }),
                  () => resolve(null),
                  { enableHighAccuracy: true, timeout: 12_000, maximumAge: 60_000 },
              )
            : resolve(null),
    );
}

/** A member of the staff arrives and leaves. */
export function CheckIn({ projects }: { projects: ProjectName[] }) {
    const { t, project: nameOf, num } = useText();
    const { me, company } = usePage<Shared>().props;
    const [project, setProject] = useState(projects[0]?.id ?? '');
    const { act, busy, problem } = useAct();
    const wanted = company!.access.parts.checkin && !['read_only', 'suspended'].includes(company!.access.state) && projects.length > 0;
    const day = today();
    const { data, again } = useLoad(
        () =>
            wanted
                ? api<{ items: RecordLine[] }>('GET', `records${query({ kind: 'checkin', from: day, to: day })}`).then(({ items }) =>
                      items.filter((one) => one.data.person === me!.id),
                  )
                : Promise.resolve(null),
        [wanted, day],
    );
    if (!wanted || !data) {
        return null;
    }
    const open = data.find((one) => !one.data.out_at);
    const send = () =>
        act('send', async () => {
            const at = await place();
            await (open
                ? api<Rec>('PATCH', `records/${open.id}`, { body: { data: at ?? {}, lock_version: open.lock_version } })
                : api<Rec>('POST', 'records', { body: { kind: 'checkin', project_id: project, data: at ?? {} } }));
            again();
        });
    const left = projects.filter((one) => !data.some((record) => record.project?.id === one.id));

    return (
        <Section title={t('checkin.title')} note={t('checkin.note')}>
            <div className="sheet grid gap-3 p-4">
                {data.map((one) => (
                    <p key={one.id}>
                        <strong>{one.project?.name}</strong>: {t('checkin.came', { time: num(String(one.data.in_at)) })}
                        {one.data.out_at && `, ${t('checkin.left', { time: num(String(one.data.out_at)) })}`}
                        {typeof one.data.distance === 'number' && (
                            <span className="text-soft"> ({t('checkin.distance', { n: num(one.data.distance) })})</span>
                        )}
                    </p>
                ))}
                {(open || left.length > 0) && (
                    <div className="flex flex-wrap items-end gap-2">
                        {!open && left.length > 1 && (
                            <select
                                aria-label={t('field.project')}
                                className="field max-w-xs"
                                value={project}
                                onChange={(event) => setProject(event.target.value)}
                            >
                                {left.map((one) => (
                                    <option key={one.id} value={one.id}>
                                        {nameOf(one)}
                                    </option>
                                ))}
                            </select>
                        )}
                        <Button look={open ? 'plain' : 'main'} disabled={busy !== null} onClick={() => void send()}>
                            <MapPin className="size-5" aria-hidden />
                            {t(busy ? 'checkin.finding' : open ? 'checkin.leave' : 'checkin.arrive')}
                        </Button>
                    </div>
                )}
                {problem && <p className="font-medium text-stop">{problem}</p>}
            </div>
        </Section>
    );
}
