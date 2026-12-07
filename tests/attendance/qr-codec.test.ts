/** Author: LIM SHEREEN (2509846) | Real QR encoder/decoder software round-trip (no physical camera claim). */
import { expect, it } from 'vitest';
import { BarcodeFormat, BinaryBitmap, HybridBinarizer, QRCodeReader, QRCodeWriter, RGBLuminanceSource } from '@zxing/library';
import { decodeAttendanceQr, encodeAttendanceQr } from '../../src/services/attendance';
it('decodes a genuine QR bit matrix back to the session-bound credential payload', () => {
  const text = encodeAttendanceQr(7, 'isolated-test-signed-credential');
  const matrix = new QRCodeWriter().encode(text, BarcodeFormat.QR_CODE, 320, 320, new Map());
  const pixels = new Uint8ClampedArray(320 * 320);
  for (let y = 0; y < 320; y++) for (let x = 0; x < 320; x++) pixels[y * 320 + x] = matrix.get(x, y) ? 0 : 255;
  const result = new QRCodeReader().decode(new BinaryBitmap(new HybridBinarizer(new RGBLuminanceSource(pixels, 320, 320))));
  expect(decodeAttendanceQr(result.getText())).toEqual({ session_id: 7, credential: 'isolated-test-signed-credential' });
});