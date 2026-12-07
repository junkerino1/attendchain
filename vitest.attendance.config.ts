/** Author: LIM SHEREEN (2509846) | Focused M2 frontend test configuration. */
import { defineConfig } from 'vitest/config';
export default defineConfig({ test: { environment: 'jsdom', include: ['tests/attendance/**/*.test.{ts,tsx}'], restoreMocks: true, clearMocks: true } });