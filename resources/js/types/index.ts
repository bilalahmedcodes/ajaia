import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash: Flash;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}

export interface Flash {
    success?: string | null;
}

export type DocRole = 'owner' | 'editor' | 'viewer';

export interface OwnedDocumentSummary {
    id: number;
    title: string;
    updated_at: string;
    shares_count: number;
}

export interface SharedDocumentSummary {
    id: number;
    title: string;
    updated_at: string;
    owner: { name: string; email: string };
    role: Exclude<DocRole, 'owner'>;
}

export interface DocumentPayload {
    id: number;
    title: string;
    content: string;
    version: number;
    updated_at: string;
    owner: { name: string; email: string };
}

export interface DocumentAccess {
    role: DocRole;
    can_edit: boolean;
    can_share: boolean;
    can_delete: boolean;
}

export interface DocumentShareItem {
    id: number;
    role: Exclude<DocRole, 'owner'>;
    user: { name: string; email: string };
}
