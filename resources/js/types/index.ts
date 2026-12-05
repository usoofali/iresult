export * from './auth';

export type FlashMessages = {
    success?: string | null;
    error?: string | null;
};

export type InstitutionSettings = {
    institution_name: string;
    institution_short_name: string;
    address: string;
    logo_path: string;
    primary_color: string;
    email: string | null;
    phone: string | null;
    website: string | null;
    footer_text: string;
};
