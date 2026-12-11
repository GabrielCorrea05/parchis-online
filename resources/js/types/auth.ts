export type User = {
    id: number;
    name: string;
    username: string;
    email: string;
    avatar?: string;
    email_verified_at?: string | null;
    created_at?: string;
    updated_at?: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User | null;
};

export type Flash = {
    status?: string | null;
};

export type ProfileStats = {
    gamesPlayed: number;
    gamesWon: number;
    winRate: number;
};

export type ProfileHistoryEntry = {
    code: string;
    won: boolean;
    playerCount: number;
    durationSeconds: number;
    finishedAt: string | null;
    color: string;
};

export type UserProfile = {
    username: string;
    email: string;
    memberSince: string | null;
};
