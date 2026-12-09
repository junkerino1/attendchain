export interface VenueClosure {
  id: number;
  start_at: string | number;
  end_at: string | number;
  reason: string;
  status: string;
}

export interface VenueRecord {
  id: number;
  code: string;
  venue_type: string;
  capacity: number;
  access_type: string;
  availability_status: string;
  unavailabilities: VenueClosure[];
  latitude?: number | null;
  longitude?: number | null;
  geofence_radius_meters?: number | null;
}

export interface VenuePayload {
  code: string;
  venue_type: 'hall' | 'classroom' | 'lab';
  capacity: number;
  access_type: 'all';
  latitude?: number | null;
  longitude?: number | null;
  geofence_radius_meters?: number | null;
}

const invalid = (): never => {
  throw new Error('The venue response is invalid. Please try again.');
};

const asObject = (item: unknown): Record<string, unknown> =>
  item !== null && typeof item === 'object' && !Array.isArray(item)
    ? (item as Record<string, unknown>)
    : invalid();

const asText = (item: unknown): string => (typeof item === 'string' ? item : invalid());

const asNonNegativeInt = (item: unknown): number =>
  typeof item === 'number' && Number.isSafeInteger(item) && item >= 0 ? item : invalid();

const asTimestamp = (item: unknown): string | number =>
  typeof item === 'string' || (typeof item === 'number' && Number.isFinite(item)) ? item : invalid();

const asCoordinate = (item: unknown, min: number, max: number): number | null => {
  if (item === null) return null;
  if (typeof item === 'number' && Number.isFinite(item) && item >= min && item <= max) return item;
  return invalid();
};

const asGeofenceRadius = (item: unknown): number | null => {
  if (item === null) return null;
  if (typeof item === 'number' && Number.isSafeInteger(item) && item >= 1 && item <= 5000) return item;
  return invalid();
};

const parseClosure = (item: unknown): VenueClosure => {
  const closure = asObject(item);
  return {
    id: asNonNegativeInt(closure.id),
    start_at: asTimestamp(closure.start_at),
    end_at: asTimestamp(closure.end_at),
    reason: closure.reason === null ? '' : asText(closure.reason),
    status: asText(closure.status),
  };
};

export function parseVenueRecord(item: unknown): VenueRecord {
  const venue = asObject(item);
  if (venue.unavailabilities !== undefined && !Array.isArray(venue.unavailabilities)) {
    return invalid();
  }
  const availabilityStatus =
    venue.availability_status === undefined
      ? 'available'
      : asText(venue.availability_status);
  const closures = Array.isArray(venue.unavailabilities)
    ? venue.unavailabilities.map(parseClosure)
    : [];

  const record: VenueRecord = {
    id: asNonNegativeInt(venue.id),
    code: asText(venue.code),
    venue_type: asText(venue.venue_type),
    capacity: asNonNegativeInt(venue.capacity),
    access_type: asText(venue.access_type),
    availability_status: availabilityStatus,
    unavailabilities: closures,
  };

  if (Object.prototype.hasOwnProperty.call(venue, 'latitude')) {
    record.latitude = asCoordinate(venue.latitude, -90, 90);
  }
  if (Object.prototype.hasOwnProperty.call(venue, 'longitude')) {
    record.longitude = asCoordinate(venue.longitude, -180, 180);
  }
  if (Object.prototype.hasOwnProperty.call(venue, 'geofence_radius_meters')) {
    record.geofence_radius_meters = asGeofenceRadius(venue.geofence_radius_meters);
  }

  return record;
}

export function parseVenueList(value: unknown): VenueRecord[] {
  const envelope = asObject(value);
  if (envelope.success !== true) {
    throw new Error(typeof envelope.message === 'string' ? envelope.message : 'Could not load venues.');
  }
  const data = asObject(envelope.data);
  if (!Array.isArray(data.venues)) return invalid();
  return data.venues.map((item) => parseVenueRecord(item));
}
