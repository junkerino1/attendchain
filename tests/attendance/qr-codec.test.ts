/** Author: LIM SHEREEN (2509846) | Real QR encoder/decoder software round-trip (no physical camera claim). */
import { expect, it } from 'vitest';
import { BarcodeFormat, BinaryBitmap, HybridBinarizer, QRCodeReader, QRCodeWriter, RGBLuminanceSource } from '@zxing/library';
import { decodeAttendanceQr, encodeAttendanceQr } from '../../src/services/attendance';
it('decodes a genuine QR bit matrix back to the session-bound credential payload', () => {
  const token = `${btoa(JSON.stringify({ alg: 'HS256', typ: 'JWT' })).replace(/=+$/, '')}.${btoa(JSON.stringify({ purpose: 'attendance_qr', sid: 7 })).replace(/=+$/, '')}.signature`;
  const text = encodeAttendanceQr(token);
  const matrix = new QRCodeWriter().encode(text, BarcodeFormat.QR_CODE, 320, 320, new Map());
  const pixels = new Uint8ClampedArray(320 * 320);
  for (let y = 0; y < 320; y++) for (let x = 0; x < 320; x++) pixels[y * 320 + x] = matrix.get(x, y) ? 0 : 255;
  const result = new QRCodeReader().decode(new BinaryBitmap(new HybridBinarizer(new RGBLuminanceSource(pixels, 320, 320))));
  expect(decodeAttendanceQr(result.getText())).toEqual({ session_id: 7, credential: token });
});it('accepts an HS256 JWT without assumed audience, purpose, type or session claims', () => {
  const encode = (value: object) => btoa(JSON.stringify(value)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const token = `${encode({ alg: 'HS256' })}.${encode({ version: 2 })}.signature`;
  expect(decodeAttendanceQr(token)).toEqual({ credential: token });
});
