import { toast } from 'sonner';

type PdfPayload = {
    title: string;
    file: string;
    columns: string[];
    rows: string[][];
    total: number;
    truncated: boolean;
    generated_at: string;
};

/** Brand navy and ink, as RGB for jsPDF. */
const NAVY: [number, number, number] = [22, 58, 110];
const INK: [number, number, number] = [11, 36, 71];

export function exportUrl(base: string, params: URLSearchParams): string {
    const query = params.toString();

    return query ? `${base}?${query}` : base;
}

/**
 * The CSV streams from the server straight to disk, so it is a plain
 * navigation — no row ever passes through the page.
 */
export function downloadCsv(base: string, params: URLSearchParams) {
    params.set('format', 'csv');

    const link = document.createElement('a');
    link.href = exportUrl(base, params);
    document.body.appendChild(link);
    link.click();
    link.remove();
}

/**
 * The PDF is typeset here: the server sends the rows as JSON, and jsPDF
 * (loaded only now, on first use) lays them out on landscape A4.
 */
export async function downloadPdf(
    base: string,
    params: URLSearchParams,
    filters: string[],
) {
    params.set('format', 'pdf');

    const response = await fetch(exportUrl(base, params), {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        toast.error(
            response.status === 403
                ? 'You are not allowed to export this list.'
                : 'The export failed. Try again in a moment.',
        );

        return;
    }

    const data = (await response.json()) as PdfPayload;
    const [{ jsPDF }, { autoTable }] = await Promise.all([
        import('jspdf'),
        import('jspdf-autotable'),
    ]);

    const doc = new jsPDF({
        orientation: 'landscape',
        unit: 'pt',
        format: 'a4',
    });
    const width = doc.internal.pageSize.getWidth();
    const height = doc.internal.pageSize.getHeight();
    const generated = new Date(data.generated_at).toLocaleString();

    const subtitle = [
        data.truncated
            ? `First ${data.rows.length.toLocaleString()} of ${data.total.toLocaleString()} rows — export CSV for all of them`
            : `${data.total.toLocaleString()} ${data.total === 1 ? 'row' : 'rows'}`,
        ...filters,
    ].join('  ·  ');

    autoTable(doc, {
        head: [data.columns.map(latin)],
        body: data.rows.map((row) => row.map(latin)),
        startY: 78,
        margin: { top: 56, right: 32, bottom: 40, left: 32 },
        styles: {
            fontSize: 8,
            cellPadding: 4,
            overflow: 'linebreak',
            textColor: INK,
            lineColor: [226, 232, 240],
            lineWidth: 0.5,
        },
        headStyles: { fillColor: NAVY, textColor: 255, fontStyle: 'bold' },
        alternateRowStyles: { fillColor: [245, 247, 251] },
        didDrawPage: () => {
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(15);
            doc.setTextColor(...INK);
            doc.text(latin(`Ghelys · ${data.title}`), 32, 40);

            doc.setFont('helvetica', 'normal');
            doc.setFontSize(8.5);
            doc.setTextColor(100, 116, 139);
            doc.text(latin(subtitle), 32, 56, { maxWidth: width - 64 });

            doc.text(`Generated ${latin(generated)}`, 32, height - 20);
            doc.text(
                `Page ${doc.getCurrentPageInfo().pageNumber}`,
                width - 32,
                height - 20,
                { align: 'right' },
            );
        },
    });

    doc.save(data.file);
}

/**
 * jsPDF's built-in fonts cover Latin-1 only; swap the punctuation that
 * would otherwise print as garbage.
 */
function latin(text: string): string {
    return text
        .replace(/[–—]/g, '-')
        .replace(/[‘’]/g, "'")
        .replace(/[“”]/g, '"')
        .replace(/…/g, '...')
        .replace(/→/g, '->');
}
