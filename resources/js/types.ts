import type { PageProps as InertiaPageProps } from '@inertiajs/core';

export type Locale = 'bn' | 'en';
export type Right =
    | 'company.manage'
    | 'projects.write'
    | 'logs.write'
    | 'logs.approve'
    | 'summaries.create'
    | 'read'
    | 'money.see'
    | 'money.approve'
    | 'records.approve'
    | 'plan.write'
    | 'site.write'
    | 'people.write'
    | 'store.write'
    | 'store.see'
    | 'party.write';
export type Role = 'owner' | 'manager' | 'engineer' | 'accountant' | 'storekeeper' | 'viewer';
export type LogStatus = 'draft' | 'processing' | 'review' | 'pending_approval' | 'approved';

export interface Usage {
    used: number;
    limit: number | null;
    warn: boolean;
    full: boolean;
}

export interface Access {
    state: 'trial' | 'active' | 'grace' | 'read_only' | 'suspended';
    plan: string | null;
    plan_name: string | null;
    trial: boolean;
    ends_at: string | null;
    grace_until: string | null;
    platforms: string[];
    summary_reports: boolean;
    hide_geckox_mark: boolean;
    /** What the AI may do now: everything, only read the typed note, or nothing. */
    ai: 'full' | 'text' | 'none';
    /** The AI is a free service that may use and read the note. */
    ai_free: boolean;
    usage: Record<'ai_logs' | 'voice_minutes' | 'storage_mb' | 'users' | 'projects' | 'mobile_devices' | 'desktop_devices', Usage>;
    /** Every part and kind of record: does the package have it? */
    parts: Record<string, boolean>;
    photos_per_log: number | null;
    resets_at: string | null;
}

export interface Shared extends InertiaPageProps {
    /** The look an administrator chose. A picture that is null is drawn. */
    brand: { name: string; light: string | null; dark: string | null; icon: string | null };
    locale: Locale;
    digits: Locale;
    /** The main site, geckox.net. */
    site: string;
    supportEmail: string;
    flash: { success: string | null; error: string | null };
    me: { id: string; name: string; consented: boolean } | null;
    company: {
        id: string;
        name: string;
        role: Role;
        rights: Record<Right, boolean>;
        access: Access;
        deleting: boolean;
        /** The subjects this person may open, in the order of the menu. */
        areas: { area: string; label: string; short: string; open: boolean }[];
        all: { id: string; name: string }[];
    } | null;
    unread: number;
    announcement: { id: string; text_bn: string; text_en: string } | null;
}

export interface ProjectName {
    id: string;
    code: string;
    name_bn: string;
    name_en: string | null;
}

export interface Project extends ProjectName {
    client: string | null;
    consultant: string | null;
    location: string | null;
    starts_on: string | null;
    ends_on: string | null;
    status: 'active' | 'archived';
    latitude: number | null;
    longitude: number | null;
    glossary_terms: string[];
    member_ids: string[];
    lock_version: number;
}

export interface LogLine {
    id: string;
    project: ProjectName;
    number: number;
    date: string;
    shift: string;
    log_type: 'normal' | 'no_work';
    no_work_reason: string | null;
    status: LogStatus;
    revision: number;
    language: Locale;
    summary_bn: string | null;
    summary_en: string | null;
    problem: string | null;
    lock_version: number;
    author: { id: string; name: string } | null;
    approved_at: string | null;
    updated_at: string;
}

export type Row = Record<string, string | number | boolean | null>;

export interface Item {
    id: string;
    section: string;
    position: number;
    data: Row;
    source: { type: 'voice' | 'photo' | 'note' | 'user'; id: string | null; start_ms: number | null; end_ms: number | null };
    spoken: string | null;
    confidence: number | null;
    needs_check: boolean;
    lock_version: number;
}

export interface Photo {
    id: string;
    log_id: string;
    position: number;
    caption_bn: string | null;
    caption_en: string | null;
    category: string | null;
    related_section: string | null;
    include_in_report: boolean;
    needs_check: boolean;
    taken_at: string | null;
    taken_from: 'exif' | 'phone' | 'upload' | null;
    width: number;
    height: number;
    /** A copy with notes drawn on it exists. */
    marked: boolean;
    lock_version: number;
}

export interface Segment {
    start_ms: number;
    end_ms: number;
    text: string;
}

export interface VoiceNote {
    id: string;
    log_id: string;
    position: number;
    duration_ms: number;
    has_audio: boolean;
    transcript: string | null;
    segments: Segment[];
    transcript_edited: boolean;
    recorded_at: string | null;
    lock_version: number;
}

export interface Step {
    step: 'transcribe' | 'photos' | 'extract';
    state: 'next' | 'waiting' | 'running' | 'done' | 'failed';
    done: number;
    total: number;
}

export interface Log extends LogLine {
    weather: string | null;
    weather_note: string | null;
    hours_lost: number | null;
    capture_notes: string | null;
    return_note: string | null;
    process_count: number;
    open_questions: string[];
    carried_from: string | null;
    submitted_by: { id: string; name: string } | null;
    submitted_at: string | null;
    approved_by: { id: string; name: string } | null;
    items: Record<string, Item[]>;
    photos: Photo[];
    voice_notes: VoiceNote[];
    progress: { steps: Step[]; waiting_for: 'budget' | 'provider' | null } | null;
}

export interface FieldRule {
    name: string;
    type: 'text' | 'int' | 'number' | 'enum' | 'bool';
    required: boolean;
    max: number | null;
    options: string[] | null;
}

/** Lists and limits the server and every app share. */
export interface Lists {
    sections: Record<string, FieldRule[]>;
    units: string[];
    shifts: string[];
    weather: string[];
    no_work_reasons: string[];
    photo_categories: string[];
    upload: { part_bytes: number; voice_bytes: number; photo_bytes: number; voice_seconds: number; voice_notes_per_log: number };
}

export interface Report {
    id: string;
    log_id: string | null;
    type: 'daily' | 'weekly' | 'monthly';
    language: Locale;
    revision: number;
    from: string;
    to: string;
    draft: boolean;
    status: 'waiting' | 'building' | 'ready' | 'failed';
    translated: boolean;
    file_name: string;
    bytes: number | null;
    pages: number | null;
    verify_url: string | null;
    revoked_at: string | null;
    created_at: string;
}

export interface ShareLink {
    id: string;
    expires_at: string;
    revoked_at: string | null;
    works: boolean;
    views: number;
    created_at: string;
    url?: string;
    acknowledgements: { id: string; name: string; organisation: string | null; note: string | null; created_at: string }[];
}

export interface Signatory {
    slot: 'prepared' | 'checked' | 'approved';
    name: string | null;
    title: string | null;
    has_signature: boolean;
}

export interface Profile {
    id: string;
    name: string;
    name_bn: string | null;
    name_en: string | null;
    address_bn: string | null;
    address_en: string | null;
    phone: string | null;
    email: string | null;
    color: string;
    report_language: Locale;
    report_digits: Locale;
    photo_date_stamp: boolean;
    footer: string | null;
    lock_version: number;
    has_logo: boolean;
    has_seal: boolean;
    signatories: Signatory[];
    support_until: string | null;
    delete_requested_at: string | null;
}

export interface Member {
    id: string;
    name: string;
    email: string;
    role: Role;
    can_approve: boolean;
    can_money: boolean;
}
