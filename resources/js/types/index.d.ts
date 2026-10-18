export type AuthUser = {
    id: number;
    name: string;
    email: string;
};

export type Flash = {
    status: string | null;
};

export type SharedProps = {
    auth: { user: AuthUser | null };
    flash: Flash;
};

export type AuthenticatedProps = SharedProps & { auth: { user: AuthUser } };