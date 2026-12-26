const meta = (name: string): string => document.querySelector<HTMLMetaElement>(`meta[name="${name}"]`)?.content ?? '';

/** An app address with the folder the app is installed in, so to('/today') works at the root and at /construction-management. */
export const to = (path: string): string => meta('base-path') + path;

/** A file in the public folder. */
export const asset = (path: string): string => meta('asset-path') + path;
