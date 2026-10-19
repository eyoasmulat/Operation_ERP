export type AuthUser = {
    id: number;
    name: string;
    email: string;
};

export type SharedProps = {
    auth: {
        user: AuthUser | null;
        permissions: string[];
    };
    flash: {
        status?: string | null;
    };
    errors?: Record<string, string>;
};
