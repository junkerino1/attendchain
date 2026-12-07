/// <reference types="vite/client" />

interface ImportMetaEnv {
  readonly current_term?: string;
  readonly VITE_API_BASE_URL?: string;
  /** OAuth 2.0 Web client ID from Google Cloud Console. Enables "Sign in with Google". */
  readonly VITE_GOOGLE_CLIENT_ID?: string;
  /** Controls visibility of one-click Dev Login buttons on the login page (enabled unless `'false'`). */
  readonly VITE_ENABLE_DEV_LOGIN?: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}
