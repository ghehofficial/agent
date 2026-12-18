/**
 * A small RFC 4180 CSV reader: quoted fields, doubled quotes, commas and
 * newlines inside quotes, CRLF or LF, and a leading byte-order mark (Excel
 * writes one). Semicolon-separated files — Excel's export in many locales —
 * are detected from the header row.
 */
export function parseCsv(text: string): string[][] {
    const source = text.replace(/^﻿/, '');
    const firstLine = source.slice(0, source.search(/\r?\n|$/));
    const delimiter =
        (firstLine.match(/;/g)?.length ?? 0) >
        (firstLine.match(/,/g)?.length ?? 0)
            ? ';'
            : ',';

    const rows: string[][] = [];
    let row: string[] = [];
    let field = '';
    let quoted = false;

    for (let i = 0; i < source.length; i++) {
        const char = source[i];

        if (quoted) {
            if (char === '"') {
                if (source[i + 1] === '"') {
                    field += '"';
                    i++;
                } else {
                    quoted = false;
                }
            } else {
                field += char;
            }

            continue;
        }

        if (char === '"' && field === '') {
            quoted = true;
        } else if (char === delimiter) {
            row.push(field);
            field = '';
        } else if (char === '\n' || char === '\r') {
            if (char === '\r' && source[i + 1] === '\n') {
                i++;
            }

            row.push(field);
            rows.push(row);
            row = [];
            field = '';
        } else {
            field += char;
        }
    }

    if (field !== '' || row.length > 0) {
        row.push(field);
        rows.push(row);
    }

    // Spreadsheets love trailing blank lines.
    return rows.filter((cells) => cells.some((cell) => cell.trim() !== ''));
}

/** One CSV line, quoted wherever a cell needs it. */
export function toCsvLine(cells: string[]): string {
    return cells
        .map((cell) =>
            /[",\r\n]/.test(cell) ? `"${cell.replace(/"/g, '""')}"` : cell,
        )
        .join(',');
}

/** Hand the browser a file to save. */
export function downloadFile(name: string, content: BlobPart, type: string) {
    const url = URL.createObjectURL(new Blob([content], { type }));
    const link = document.createElement('a');

    link.href = url;
    link.download = name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}
