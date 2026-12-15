import type { Tone } from '@/components/status-badge';
import type { Option } from '@/types';

export type VehicleStatus = {
    id: number;
    code: string;
    name: string;
    kind: 'system' | 'unavailable';
    colour: Tone;
    requires_reason: boolean;
    is_active: boolean;
    vehicles_count?: number;
};

export type Vehicle = {
    id: number;
    plate: string;
    plate_country: string;
    vin: string;
    year: number;
    colour: string;
    fuel_type: string;
    fuel_type_label: string;
    transmission: string;
    transmission_label: string;
    seats: number;
    odometer_km: number;
    ownership: string;
    ownership_label: string;
    lessor: string | null;
    notes: string | null;
    retired_on: string | null;
    branch_id: number;
    category_id: number;
    model_id: number;
    branch?: { id: number; code: string; name: string };
    category?: { id: number; code: string; name: string };
    model?: { id: number; name: string; make: string | null };
    status?: VehicleStatus;
    created_at: string | null;
    can: { update?: boolean; change_status?: boolean; transfer?: boolean };
};

export type Transfer = {
    id: number;
    status: 'requested' | 'in_transit' | 'completed' | 'cancelled';
    status_label: string;
    vehicle?: {
        id: number;
        plate: string;
        odometer_km: number;
        model: string | null;
    };
    from_branch?: { id: number; code: string; name: string };
    to_branch?: { id: number; code: string; name: string };
    expected_on: string | null;
    notes: string | null;
    requested_at: string;
    dispatched_at: string | null;
    dispatch_km: number | null;
    dispatch_fuel: string | null;
    driver_name: string | null;
    received_at: string | null;
    receive_km: number | null;
    receive_fuel: string | null;
    cancelled_at: string | null;
    can: { dispatch?: boolean; receive?: boolean; cancel?: boolean };
};

export type MakeOption = Option & { models: Option[] };

export const transferTone: Record<Transfer['status'], Tone> = {
    requested: 'warning',
    in_transit: 'info',
    completed: 'success',
    cancelled: 'neutral',
};
