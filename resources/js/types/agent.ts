export type RunStatus = 'running' | 'waiting' | 'done' | 'failed' | 'stopped';

export type Step = {
    id: number;
    kind: 'user' | 'text' | 'tool' | 'approval' | 'note' | 'error';
    tool: string | null;
    system: string | null;
    input: Record<string, unknown> | null;
    output: string | null;
    status: string;
    ms: number | null;
    at: string | null;
};

export type JsonSchema = {
    type?: string;
    properties?: Record<string, JsonSchema & { description?: string }>;
    required?: string[];
    enum?: string[];
    description?: string;
};

export type PendingCall = {
    id: string;
    label: string;
    system: string;
    input: Record<string, unknown>;
    schema: JsonSchema | null;
};

export type Run = {
    id: string;
    title: string;
    status: RunStatus;
    model: string;
    effort: string;
    key_source: 'own' | 'workspace' | 'demo' | 'embed';
    source: string;
    error: string | null;
    calls: number;
    tokens: number;
    systems: string[];
    steps: Step[];
    pending: PendingCall[];
    created_at: string | null;
};

export type Pick = { value: string; label: string; kind: string };

export type Task = {
    key: string;
    title: string;
    system: string;
    label: string;
    systems: string[];
    prompt: string;
    input: string | null;
};
