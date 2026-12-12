import React, { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { Alert, Button as AntButton } from 'antd';
import { Crosshair, Trash2 } from 'lucide-react';
import { AppLayout } from '../../components/layout/AppLayout';
import { Page } from '../../components/layout/Page';
import { AcademicSurface } from '../../components/common/AcademicSurface';
import { Card } from '../../components/common/Card';
import { Button } from '../../components/common/Button';
import { Badge } from '../../components/common/Badge';
import { FormActions, SelectField, TextField } from '../../components/common/Field';
import { LoadingIndicator } from '../../components/common/LoadingIndicator';
import { ServicesPage } from '../ServicesPage';
import { useAuth } from '../../context/AuthContext';
import { useToast } from '../../context/ToastContext';
import { api } from '../../services/api';
import { captureBrowserLocation } from '../../services/attendanceDevice';
import type { VenuePayload, VenueRecord } from '../../services/venues';

type VenueType = VenuePayload['venue_type'];
type VenueFieldKey =
  | 'code'
  | 'venue_type'
  | 'capacity'
  | 'access_type'
  | 'latitude'
  | 'longitude'
  | 'geofence_radius_meters';

type FieldErrors = Partial<Record<VenueFieldKey, string>>;

type ErrorWithFields = Error & {
  fieldErrors?: Record<string, string[]>;
};

const BACK_LINK = { to: '/admin/venues', label: 'Venues' };

function normalizeVenueType(value: string): VenueType {
  if (value === 'hall' || value === 'classroom' || value === 'lab') return value;
  return 'classroom';
}

const VenueClosureView: React.FC = () => {
  const { venueId } = useParams();
  const { user } = useAuth();
  const [venue, setVenue] = useState<VenueRecord | null>(null);
  const [error, setError] = useState('');
  const [retry, setRetry] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    setVenue(null);
    setError('');
    api
      .getVenue(Number(venueId), controller.signal)
      .then((selected) => {
        if (controller.signal.aborted) return;
        setVenue(selected);
      })
      .catch((err) => {
        if (!controller.signal.aborted) {
          setError(err instanceof Error ? err.message : 'Could not load the venue.');
        }
      });
    return () => controller.abort();
  }, [venueId, user?.email, retry]);

  if (!venue) {
    return (
      <AppLayout heading="Venues">
        <Page title="Closure" back={BACK_LINK}>
          {error ? (
            <Alert
              type="error"
              showIcon
              title={error}
              action={<AntButton onClick={() => setRetry((value) => value + 1)}>Retry</AntButton>}
            />
          ) : (
            <LoadingIndicator label="Loading venue" />
          )}
        </Page>
      </AppLayout>
    );
  }

  const initial: Record<string, string> = {
    'body:id': String(venue.id),
    'body:venue_id': String(venue.id),
    'path:id': String(venue.id),
    'path:venue_id': String(venue.id),
    'body:code': venue.code,
    'body:venue_code': venue.code,
  };

  return (
    <ServicesPage
      operation="POST /venue/unavailabilities"
      title={`Closure · ${venue.code}`}
      initial={initial}
      back={BACK_LINK}
    />
  );
};

const VenueFormView: React.FC<{ create: boolean }> = ({ create }) => {
  const { venueId } = useParams();
  const { user } = useAuth();
  const { showToast } = useToast();
  const navigate = useNavigate();

  const [venue, setVenue] = useState<VenueRecord | null>(null);
  const [loadingVenue, setLoadingVenue] = useState(!create);
  const [loadError, setLoadError] = useState('');
  const [retry, setRetry] = useState(0);

  const [code, setCode] = useState('');
  const [venueType, setVenueType] = useState<VenueType>('classroom');
  const [capacity, setCapacity] = useState('40');
  const [accessType, setAccessType] = useState<'all'>('all');
  const [latitude, setLatitude] = useState('');
  const [longitude, setLongitude] = useState('');
  const [geofenceRadius, setGeofenceRadius] = useState('');
  const [coordsCleared, setCoordsCleared] = useState(false);

  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const [submitError, setSubmitError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const [locating, setLocating] = useState(false);
  const [locationFeedback, setLocationFeedback] = useState<{
    type: 'info' | 'error';
    message: string;
  } | null>(null);

  useEffect(() => {
    if (create) {
      setVenue(null);
      setLoadingVenue(false);
      setLoadError('');
      setCode('');
      setVenueType('classroom');
      setCapacity('40');
      setAccessType('all');
      setLatitude('');
      setLongitude('');
      setGeofenceRadius('');
      setCoordsCleared(false);
      setFieldErrors({});
      setSubmitError(null);
      setLocationFeedback(null);
      return;
    }

    const controller = new AbortController();
    setLoadingVenue(true);
    setLoadError('');
    setVenue(null);

    api
      .getVenue(Number(venueId), controller.signal)
      .then((selected) => {
        if (controller.signal.aborted) return;
        setVenue(selected);
        setCode(selected.code);
        setVenueType(normalizeVenueType(selected.venue_type));
        setCapacity(String(selected.capacity));
        setAccessType('all');
        setLatitude(selected.latitude != null ? String(selected.latitude) : '');
        setLongitude(selected.longitude != null ? String(selected.longitude) : '');
        setGeofenceRadius(
          selected.geofence_radius_meters != null ? String(selected.geofence_radius_meters) : ''
        );
        setCoordsCleared(false);
        setFieldErrors({});
        setSubmitError(null);
        setLocationFeedback(null);
      })
      .catch((err) => {
        if (!controller.signal.aborted) {
          setLoadError(err instanceof Error ? err.message : 'Could not load the venue.');
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoadingVenue(false);
      });

    return () => controller.abort();
  }, [create, venueId, user?.email, retry]);

  const clearFieldError = (...keys: VenueFieldKey[]) => {
    setFieldErrors((prev) => {
      if (!keys.some((key) => prev[key])) return prev;
      const next = { ...prev };
      for (const key of keys) delete next[key];
      return next;
    });
  };

  const handleUseCurrentLocation = async () => {
    if (locating || saving) return;
    setLocating(true);
    setLocationFeedback(null);
    clearFieldError('latitude', 'longitude');
    try {
      const result = await captureBrowserLocation();
      if (!result) {
        setLocationFeedback({
          type: 'error',
          message:
            'Could not access your current location. Check browser location permissions or enter coordinates manually.',
        });
        return;
      }
      setLatitude(result.latitude.toFixed(7));
      setLongitude(result.longitude.toFixed(7));
      setCoordsCleared(false);
      const accuracyNote =
        result.location_accuracy_meters != null
          ? ` (±${Math.round(result.location_accuracy_meters)} m accuracy)`
          : '';
      setLocationFeedback({
        type: 'info',
        message: `Current coordinates filled${accuracyNote}.`,
      });
    } catch {
      setLocationFeedback({
        type: 'error',
        message:
          'Could not access your current location. Check browser location permissions or enter coordinates manually.',
      });
    } finally {
      setLocating(false);
    }
  };

  const handleClearCoordinates = () => {
    setLatitude('');
    setLongitude('');
    setCoordsCleared(true);
    setLocationFeedback(null);
    clearFieldError('latitude', 'longitude');
  };

  const handleSubmit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (saving) return;

    const errors: FieldErrors = {};
    const trimmedCode = (create ? code : venue?.code ?? code).trim();

    if (!trimmedCode) {
      errors.code = 'Venue code is required.';
    } else if (trimmedCode.length > 30) {
      errors.code = 'Venue code must be 30 characters or fewer.';
    }

    const capText = capacity.trim();
    const parsedCapacity = Number(capText);
    if (!capText || !Number.isInteger(parsedCapacity) || parsedCapacity < 1) {
      errors.capacity = 'Capacity must be a whole number of at least 1.';
    }

    const latText = latitude.trim();
    const lngText = longitude.trim();
    const hasLat = latText !== '';
    const hasLng = lngText !== '';
    let parsedLat: number | undefined;
    let parsedLng: number | undefined;

    if (hasLat !== hasLng) {
      const pairMsg = 'Both latitude and longitude must be provided together.';
      if (!hasLat) errors.latitude = pairMsg;
      if (!hasLng) errors.longitude = pairMsg;
    } else if (hasLat && hasLng) {
      parsedLat = Number(latText);
      parsedLng = Number(lngText);
      if (!Number.isFinite(parsedLat) || parsedLat < -90 || parsedLat > 90) {
        errors.latitude = 'Latitude must be between -90 and 90.';
      }
      if (!Number.isFinite(parsedLng) || parsedLng < -180 || parsedLng > 180) {
        errors.longitude = 'Longitude must be between -180 and 180.';
      }
    }

    const radiusText = geofenceRadius.trim();
    let parsedRadius: number | undefined;
    if (radiusText !== '') {
      parsedRadius = Number(radiusText);
      if (!Number.isInteger(parsedRadius) || parsedRadius < 1 || parsedRadius > 5000) {
        errors.geofence_radius_meters =
          'Geofence radius must be a whole number between 1 and 5000 meters.';
      }
    }

    if (Object.keys(errors).length > 0) {
      setFieldErrors(errors);
      setSubmitError('Please fix the highlighted fields before saving.');
      return;
    }

    setFieldErrors({});
    setSubmitError(null);
    setSaving(true);

    const payload: VenuePayload = {
      code: trimmedCode,
      venue_type: venueType,
      capacity: parsedCapacity,
      access_type: accessType,
    };

    if (create) {
      if (hasLat && hasLng && parsedLat !== undefined && parsedLng !== undefined) {
        payload.latitude = parsedLat;
        payload.longitude = parsedLng;
      }
      if (radiusText !== '' && parsedRadius !== undefined) {
        payload.geofence_radius_meters = parsedRadius;
      }
    } else {
      const hadCoords = venue?.latitude != null || venue?.longitude != null;
      const hadRadius = venue?.geofence_radius_meters != null;

      if (hasLat && hasLng && parsedLat !== undefined && parsedLng !== undefined) {
        payload.latitude = parsedLat;
        payload.longitude = parsedLng;
      } else if (coordsCleared || hadCoords) {
        payload.latitude = null;
        payload.longitude = null;
      }

      if (radiusText !== '' && parsedRadius !== undefined) {
        payload.geofence_radius_meters = parsedRadius;
      } else if (hadRadius) {
        payload.geofence_radius_meters = null;
      }
    }

    try {
      if (create) {
        await api.createVenue(payload);
        showToast(`Venue ${trimmedCode} created.`, 'success');
      } else {
        await api.updateVenue(payload);
        showToast(`Venue ${trimmedCode} updated.`, 'success');
      }
      navigate('/admin/venues');
    } catch (err) {
      const apiErr = err as ErrorWithFields;
      const mapped: FieldErrors = {};
      const extraMessages: string[] = [];

      if (apiErr?.fieldErrors && typeof apiErr.fieldErrors === 'object') {
        const knownKeys: Record<string, VenueFieldKey> = {
          code: 'code',
          venue_code: 'code',
          venue_type: 'venue_type',
          capacity: 'capacity',
          access_type: 'access_type',
          latitude: 'latitude',
          longitude: 'longitude',
          geofence_radius_meters: 'geofence_radius_meters',
        };
        for (const [rawKey, messages] of Object.entries(apiErr.fieldErrors)) {
          const firstMsg = Array.isArray(messages)
            ? messages.find((item) => typeof item === 'string' && item.trim().length > 0)
            : undefined;
          if (!firstMsg) continue;
          const mappedKey = knownKeys[rawKey];
          if (mappedKey) {
            mapped[mappedKey] = firstMsg;
          } else {
            extraMessages.push(firstMsg);
          }
        }
      }

      if (Object.keys(mapped).length > 0) {
        setFieldErrors(mapped);
      }

      const fallbackMessage = create
        ? 'Could not create the venue. Please try again.'
        : 'Could not update the venue. Please try again.';
      const baseMessage =
        err instanceof Error && err.message ? err.message : fallbackMessage;
      setSubmitError(
        extraMessages.length > 0 ? `${baseMessage} ${extraMessages.join(' ')}` : baseMessage
      );
    } finally {
      setSaving(false);
    }
  };

  const pageTitle = create ? 'Create venue' : venue ? `Edit venue · ${venue.code}` : 'Edit venue';
  const pageDescription = create
    ? 'Register a teaching venue and optionally pin its GPS coordinates for attendance geofencing.'
    : 'Update venue specifications and geofence coordinates used during student check-in.';

  const hasValidPin = (() => {
    const latText = latitude.trim();
    const lngText = longitude.trim();
    if (!latText || !lngText) return false;
    const lat = Number(latText);
    const lng = Number(lngText);
    return Number.isFinite(lat) && Number.isFinite(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180;
  })();

  const radiusPreview = (() => {
    const parsed = Number(geofenceRadius.trim());
    return geofenceRadius.trim() !== '' && Number.isInteger(parsed) && parsed >= 1 && parsed <= 5000
      ? parsed
      : 50;
  })();

  if (!create && (loadingVenue || !venue)) {
    return (
      <AppLayout heading="Venues">
        <AcademicSurface>
          <Page title="Edit venue" back={BACK_LINK}>
            {loadError ? (
              <Alert
                type="error"
                showIcon
                title="Could not load venue"
                description={loadError}
                action={<AntButton onClick={() => setRetry((value) => value + 1)}>Retry</AntButton>}
              />
            ) : (
              <LoadingIndicator label="Loading venue" />
            )}
          </Page>
        </AcademicSurface>
      </AppLayout>
    );
  }

  return (
    <AppLayout heading="Venues">
      <AcademicSurface>
        <Page
          title={pageTitle}
          description={pageDescription}
          back={saving ? undefined : BACK_LINK}
          width="narrow"
        >
          <form onSubmit={handleSubmit} noValidate className="space-y-5 max-w-3xl">
            {submitError && (
              <Alert
                type="error"
                showIcon
                title={create ? 'Could not create venue' : 'Could not update venue'}
                description={submitError}
              />
            )}

            <Card title="Venue details" subtitle="Room identifier, classification, seating capacity, and access.">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <TextField
                  label="Venue code"
                  placeholder="e.g. DKA1"
                  maxLength={30}
                  required
                  disabled={!create || saving}
                  className="font-mono tabular-nums"
                  value={code}
                  error={fieldErrors.code}
                  hint={
                    !create
                      ? 'Venue code identifies this room and cannot be changed.'
                      : 'Up to 30 characters.'
                  }
                  onChange={(event) => {
                    setCode(event.target.value);
                    clearFieldError('code');
                    setSubmitError(null);
                  }}
                />

                <SelectField
                  label="Venue type"
                  value={venueType}
                  disabled={saving}
                  error={fieldErrors.venue_type}
                  onChange={(event) => {
                    setVenueType(normalizeVenueType(event.target.value));
                    clearFieldError('venue_type');
                    setSubmitError(null);
                  }}
                >
                  <option value="classroom">Classroom</option>
                  <option value="hall">Hall</option>
                  <option value="lab">Lab</option>
                </SelectField>

                <TextField
                  label="Capacity"
                  type="number"
                  min={1}
                  step={1}
                  required
                  disabled={saving}
                  className="font-mono tabular-nums"
                  value={capacity}
                  error={fieldErrors.capacity}
                  hint="Total student seats."
                  onChange={(event) => {
                    setCapacity(event.target.value);
                    clearFieldError('capacity');
                    setSubmitError(null);
                  }}
                />

                <SelectField
                  label="Access"
                  value={accessType}
                  disabled={saving}
                  error={fieldErrors.access_type}
                  onChange={(event) => {
                    setAccessType(event.target.value === 'all' ? 'all' : 'all');
                    clearFieldError('access_type');
                    setSubmitError(null);
                  }}
                >
                  <option value="all">Everyone</option>
                </SelectField>
              </div>
            </Card>

            <Card
              title="Geofence & Coordinates"
              subtitle="Optional GPS pin used to verify student proximity during attendance check-in."
              actions={
                hasValidPin ? (
                  <Badge variant="neutral" className="font-mono tabular-nums">
                    Geofence: {radiusPreview} m
                  </Badge>
                ) : (
                  <Badge variant="neutral">No GPS pin</Badge>
                )
              }
            >
              <div className="space-y-4">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <TextField
                    label="Latitude"
                    type="number"
                    step="0.0000001"
                    min={-90}
                    max={90}
                    placeholder="e.g. 3.2155000"
                    disabled={saving}
                    className="font-mono tabular-nums"
                    value={latitude}
                    error={fieldErrors.latitude}
                    hint="Decimal degrees (-90 to 90)."
                    onChange={(event) => {
                      setLatitude(event.target.value);
                      if (event.target.value.trim() !== '') setCoordsCleared(false);
                      clearFieldError('latitude', 'longitude');
                      setSubmitError(null);
                    }}
                  />

                  <TextField
                    label="Longitude"
                    type="number"
                    step="0.0000001"
                    min={-180}
                    max={180}
                    placeholder="e.g. 101.7285000"
                    disabled={saving}
                    className="font-mono tabular-nums"
                    value={longitude}
                    error={fieldErrors.longitude}
                    hint="Decimal degrees (-180 to 180)."
                    onChange={(event) => {
                      setLongitude(event.target.value);
                      if (event.target.value.trim() !== '') setCoordsCleared(false);
                      clearFieldError('latitude', 'longitude');
                      setSubmitError(null);
                    }}
                  />
                </div>

                <div className="sm:max-w-xs">
                  <TextField
                    label="Geofence radius (meters)"
                    type="number"
                    min={1}
                    max={5000}
                    step={1}
                    placeholder="50 (default)"
                    disabled={saving}
                    className="font-mono tabular-nums"
                    value={geofenceRadius}
                    error={fieldErrors.geofence_radius_meters}
                    hint="Integer from 1 to 5000 m. Defaults to 50 m when left blank."
                    onChange={(event) => {
                      setGeofenceRadius(event.target.value);
                      clearFieldError('geofence_radius_meters');
                      setSubmitError(null);
                    }}
                  />
                </div>

                <div className="flex flex-wrap items-center gap-2 pt-1">
                  <Button
                    variant="secondary"
                    size="sm"
                    onClick={handleUseCurrentLocation}
                    loading={locating}
                    disabled={saving}
                  >
                    {!locating && <Crosshair className="h-4 w-4" aria-hidden />}
                    {locating ? 'Locating…' : 'Use My Current Location'}
                  </Button>

                  <Button
                    variant="ghost"
                    size="sm"
                    onClick={handleClearCoordinates}
                    disabled={saving || (!latitude && !longitude && !coordsCleared)}
                  >
                    <Trash2 className="h-4 w-4" aria-hidden />
                    Clear coordinates
                  </Button>
                </div>

                {locationFeedback && (
                  <p
                    className={`t-callout m-0 ${
                      locationFeedback.type === 'error' ? 'text-attention' : 'text-ink-2'
                    }`}
                    role={locationFeedback.type === 'error' ? 'alert' : 'status'}
                  >
                    {locationFeedback.message}
                  </p>
                )}
              </div>
            </Card>

            <FormActions>
              <Button
                variant="ghost"
                onClick={() => navigate('/admin/venues')}
                disabled={saving}
              >
                Cancel
              </Button>
              <Button type="submit" variant="primary" loading={saving}>
                {saving
                  ? create
                    ? 'Creating venue…'
                    : 'Saving changes…'
                  : create
                    ? 'Create venue'
                    : 'Save changes'}
              </Button>
            </FormActions>
          </form>
        </Page>
      </AcademicSurface>
    </AppLayout>
  );
};

export const VenueActionPage: React.FC<{ create?: boolean; closure?: boolean }> = ({
  create = false,
  closure = false,
}) => {
  if (closure) return <VenueClosureView />;
  return <VenueFormView create={create} />;
};
