/** Public academic-term setting, configured as current_term in .env. */
export const CURRENT_TERM = import.meta.env.current_term ?? '';

/** Compact term label; API values and stored identifiers remain unchanged. */
export const formatTermCode = (code: string | null | undefined): string => (code ?? '').replace(/-/g, '');
