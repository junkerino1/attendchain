/** Fit both dimensions so even a tall timetable stays on one physical page. */
export function timetablePrintScale(width: number, height: number, pageWidth: number, pageHeight: number): number {
  if (![width, height, pageWidth, pageHeight].every((value) => Number.isFinite(value) && value > 0)) {
    throw new Error('Could not measure the timetable for printing.');
  }
  return Math.min(1, pageWidth / width, pageHeight / height);
}

export const TIMETABLE_PRINT_CSS = `
  @page { size: A4 landscape; margin: 0; }
  html, body { margin: 0 !important; padding: 0 !important; background: white !important; }
  :root {
    color-scheme: light;
    --surface: #fff; --surface-2: #f7f8fa; --canvas: #fff;
    --ink: #17181c; --ink-2: #555862; --ink-3: #6b6e78;
    --line: #d9d9d9; --line-strong: #bfc3ca;
    --slot-lecture: #3565a8; --slot-tutorial: #257b80; --slot-practical: #916d3a;
  }
  * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
  [data-timetable-control] { display: none !important; }
  [data-slot-title] { padding-right: 0 !important; }
  .timetable-print-page {
    width: 297mm; height: 209mm; padding: 8mm; box-sizing: border-box;
    overflow: hidden; break-inside: avoid; page-break-inside: avoid;
  }
  .timetable-print-viewport { position: relative; width: 100%; height: 100%; overflow: hidden; }
  .timetable-print-content {
    position: absolute; top: 0; left: 0; width: 1200px; transform-origin: top left;
    font-family: 'Segoe UI', Arial, sans-serif; color: #17181c;
  }
  .timetable-print-title { font-size: 18px; font-weight: 600; line-height: 1.4; margin: 0 0 12px; }
  .timetable-print-content [data-timetable-print-grid] { display: block !important; margin: 0 0 16px; }
  .timetable-print-content table { display: table !important; width: 100% !important; table-layout: fixed; border-collapse: collapse; }
  .timetable-print-content th, .timetable-print-content td { position: static !important; }
  .timetable-print-content table, .timetable-print-content tr { break-inside: avoid; page-break-inside: avoid; }
  .timetable-print-content th { background: #f7f8fa !important; color: #17181c !important; }
  .timetable-print-content .timetable-slot-lecture { --slot-accent: #3565a8; }
  .timetable-print-content .timetable-slot-tutorial { --slot-accent: #257b80; }
  .timetable-print-content .timetable-slot-practical { --slot-accent: #916d3a; }
  .timetable-print-content .timetable-slot { background-color: color-mix(in srgb, var(--slot-accent) 10%, white) !important; }
  @media print { html, body { width: 297mm; height: 209mm; overflow: hidden !important; } }
`;

/** An isolated document contains only the complete grids, never the app navigation or controls. */
export async function prepareTimetablePrint(title: string, source: Document = document) {
  const grids = Array.from(source.querySelectorAll<HTMLElement>('[data-timetable-print-grid]'));
  if (!grids.length) throw new Error('Load a timetable before printing.');
  const frame = source.createElement('iframe');
  frame.title = 'Timetable print layout';
  frame.setAttribute('aria-hidden', 'true');
  frame.style.cssText = 'position:fixed;left:-10000px;top:0;width:1280px;height:900px;border:0;pointer-events:none;';
  source.body.appendChild(frame);
  const dispose = () => frame.remove();
  try {
    const doc = frame.contentDocument;
    const printWindow = frame.contentWindow;
    if (!doc || !printWindow) throw new Error('The print layout could not be opened.');
    const base = doc.createElement('base'); base.href = source.baseURI; doc.head.appendChild(base);
    doc.title = title;
    const sheets: Promise<void>[] = [];
    source.querySelectorAll('style, link[rel="stylesheet"]').forEach((node) => {
      const copy = node.cloneNode(true) as HTMLStyleElement | HTMLLinkElement;
      if (copy.tagName === 'LINK') {
        (copy as HTMLLinkElement).href = (node as HTMLLinkElement).href;
        sheets.push(new Promise<void>((resolve, reject) => {
          const timer = setTimeout(() => reject(new Error('Print styles could not be loaded. Please try again.')), 10000);
          copy.onload = () => { clearTimeout(timer); resolve(); };
          copy.onerror = () => { clearTimeout(timer); reject(new Error('Print styles could not be loaded. Please try again.')); };
        }));
      }
      doc.head.appendChild(copy);
    });
    const style = doc.createElement('style'); style.textContent = TIMETABLE_PRINT_CSS; doc.head.appendChild(style);
    const page = doc.createElement('main'); page.className = 'timetable-print-page';
    const viewport = doc.createElement('div'); viewport.className = 'timetable-print-viewport';
    const content = doc.createElement('div'); content.className = 'timetable-print-content';
    const heading = doc.createElement('h1'); heading.className = 'timetable-print-title'; heading.textContent = title;
    content.appendChild(heading);
    grids.forEach((grid) => {
      const copy = grid.cloneNode(true) as HTMLElement;
      copy.className = 'timetable-print-grid'; copy.removeAttribute('aria-hidden');
      copy.querySelectorAll('[data-timetable-control]').forEach((control) => control.remove());
      content.appendChild(copy);
    });
    viewport.appendChild(content); page.appendChild(viewport); doc.body.appendChild(page);
    await Promise.all(sheets);
    await doc.fonts?.ready;
    const scale = timetablePrintScale(content.scrollWidth, content.scrollHeight, viewport.clientWidth, viewport.clientHeight);
    content.style.transform = `scale(${scale})`;
    content.style.left = `${Math.max(0, (viewport.clientWidth - content.scrollWidth * scale) / 2)}px`;
    return { frame, printWindow, dispose, scale };
  } catch (error) { dispose(); throw error; }
}

export async function printTimetable(title: string): Promise<void> {
  const prepared = await prepareTimetablePrint(title);
  prepared.printWindow.addEventListener('afterprint', prepared.dispose, { once: true });
  try { prepared.printWindow.focus(); prepared.printWindow.print(); }
  catch (error) { prepared.dispose(); throw error; }
}
