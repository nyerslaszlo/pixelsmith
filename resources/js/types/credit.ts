export type CreditBalance = {
    purchased: string;
    charged: string;
    reserved: string;
    available: string;
};

export type CreditReservation = {
    state: 'active' | 'settled' | 'released';
    maximum_amount: string;
    actual_amount: string | null;
    reserved_at: string;
    settled_at: string | null;
    released_at: string | null;
};

export type CreditPack = {
    name: string;
    amount: string;
};
