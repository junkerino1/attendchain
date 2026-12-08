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
}

export function parseVenueList(value: unknown): VenueRecord[] {
  const fail = (): never => { throw new Error('The venue response is invalid. Please try again.'); };
  const object = (item: unknown): Record<string, unknown> =>
    item !== null && typeof item === 'object' && !Array.isArray(item) ? item as Record<string, unknown> : fail();
  const text = (item: unknown): string => typeof item === 'string' ? item : fail();
  const number = (item: unknown): number => typeof item === 'number' && Number.isSafeInteger(item) && item >= 0 ? item : fail();
  const timestamp = (item: unknown): string | number =>
    typeof item === 'string' || (typeof item === 'number' && Number.isFinite(item)) ? item : fail();
  const envelope = object(value);
  if (envelope.success !== true) throw new Error(typeof envelope.message === 'string' ? envelope.message : 'Could not load venues.');
  const data = object(envelope.data);
  if (!Array.isArray(data.venues)) return fail();
  return data.venues.map((item) => {
    const venue = object(item);
    if (!Array.isArray(venue.unavailabilities)) return fail();
    return {
      id: number(venue.id), code: text(venue.code), venue_type: text(venue.venue_type),
      capacity: number(venue.capacity), access_type: text(venue.access_type),
      availability_status: text(venue.availability_status),
      unavailabilities: venue.unavailabilities.map((item) => {
        const closure = object(item);
        return { id: number(closure.id), start_at: timestamp(closure.start_at), end_at: timestamp(closure.end_at),
          reason: text(closure.reason), status: text(closure.status) };
      }),
    };
  });
}
