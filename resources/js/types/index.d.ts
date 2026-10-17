export type AuthUser = {
    name: string;
    email: string;
};

export type Can = Record<string, boolean>;

export type SharedProps = {
    auth: { user: AuthUser };
};