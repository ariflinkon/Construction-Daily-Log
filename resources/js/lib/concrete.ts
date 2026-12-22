/** What a volume of concrete needs. Wet volume, all in cubic feet, as sand and khoa are bought here. */
export interface Mix {
    cement: number;
    sand: number;
    stone: number;
    /** Dry materials take more room than the concrete they make. */
    dry: number;
    /** Extra for what is spilled, in percent. */
    waste: number;
    /** Kilograms of water for each kilogram of cement. */
    water: number;
}

/** A bag of cement is 50 kg and fills 1.25 cubic feet. */
export const BAG = { kg: 50, cft: 1.25 };
export const CFT_PER_M3 = 35.3147;

export const MIXES = ['1:1:2', '1:1.5:3', '1:2:4', '1:2.5:5', '1:3:6'];

export function readMix(text: string): [number, number, number] | null {
    const parts = text.split(':').map(Number);

    return parts.length === 3 && parts.every((part) => part > 0) ? (parts as [number, number, number]) : null;
}

const round = (value: number, places = 1): number => Number(value.toFixed(places));

export function concrete(cft: number, mix: Mix) {
    const dry = cft * mix.dry * (1 + mix.waste / 100);
    const part = dry / (mix.cement + mix.sand + mix.stone);
    const bags = (part * mix.cement) / BAG.cft;

    return {
        bags: Math.ceil(round(bags, 4)),
        exact: round(bags, 2),
        sand: round(part * mix.sand),
        stone: round(part * mix.stone),
        water: round(bags * BAG.kg * mix.water, 0),
        m3: round(cft / CFT_PER_M3, 2),
    };
}

/** Kilograms of a metre of bar: d² / 162.2, the same as on the server. */
export const barWeight = (dia: number, metres: number): number => round((metres * dia ** 2) / 162.2, 3);
