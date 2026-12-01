/**
 * Utility to structure inline question/explanation text into clean paragraphs and lists
 * without altering the underlying stored/parsed PDF text.
 */

const QUESTION_STARTERS = [
    'Yang', 'Pernyataan', 'Produk', 'Manakah', 'Berdasarkan', 'Dari', 'Di',
    'Berikut', 'Jika', 'Tentukan', 'Hitunglah', 'Berapakah', 'Apakah',
    'Siapakah', 'Bagaimanakah', 'Mengapa', 'Pasangan', 'Urutan', 'Kelompok',
    'Ciri', 'Proses', 'Hubungan', 'Nilai', 'Besar', 'Luas', 'Volume', 'Banyak',
    'Jumlah', 'Sisa', 'Hasil', 'Persamaan', 'Pertidaksamaan', 'Grafik',
    'Diagram', 'Tabel', 'Gambar', 'Nomor', 'Pilihan', 'Jawaban', 'Kesimpulan',
    'Kombinasi', 'Data', 'Kalimat', 'Zat', 'Organ', 'Bagian', 'Alat', 'Jenis',
    'Contoh', 'Penyebab', 'Akibat', 'Cara', 'Hal', 'Sifat', 'Fungsi', 'Tujuan',
    'Dampak', 'Manfaat', 'Faktor', 'Langkah', 'Unsur', 'Benda', 'Makhluk',
    'Komponen', 'Peristiwa', 'Gejala', 'Kelainan', 'Penyakit', 'Kegiatan',
];

const STARTER_REGEX = new RegExp(
    `\\s+(?=(?:${QUESTION_STARTERS.join('|')})\\b)`
);

const CONCLUDING_HINT_REGEX =
    /(?:\.{2,}|…|\?|:)\s*$|(?:\b(?:adalah|ditunjukkan|merupakan|nomor|yang\s+(?:benar|tepat|salah|tidak)|tersebut|di\s+atas|berapakah|manakah|tentukan|hitunglah)\b)/i;

const ABBREVIATION_END_REGEX = /\b(?:dr|prof|yth|dll|dsb|dst|no|hal|hlm|dkk|tsb|sbb)\.\s*$/i;

const ROMAN_LOWER = ['i', 'ii', 'iii', 'iv', 'v', 'vi', 'vii', 'viii', 'ix', 'x'];
const ROMAN_UPPER = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X'];

const LIST_STYLES = [
    {
        name: 'num-paren',
        getLabel: (idx) => `${idx + 1})`,
    },
    {
        name: 'num-wrapped',
        getLabel: (idx) => `(${idx + 1})`,
    },
    {
        name: 'num-dot',
        getLabel: (idx) => `${idx + 1}.`,
    },
    {
        name: 'upper-paren',
        getLabel: (idx) => (idx < 26 ? `${String.fromCharCode(65 + idx)})` : null),
    },
    {
        name: 'upper-wrapped',
        getLabel: (idx) => (idx < 26 ? `(${String.fromCharCode(65 + idx)})` : null),
    },
    {
        name: 'upper-dot',
        getLabel: (idx) => (idx < 26 ? `${String.fromCharCode(65 + idx)}.` : null),
    },
    {
        name: 'lower-paren',
        getLabel: (idx) => (idx < 26 ? `${String.fromCharCode(97 + idx)})` : null),
    },
    {
        name: 'lower-wrapped',
        getLabel: (idx) => (idx < 26 ? `(${String.fromCharCode(97 + idx)})` : null),
    },
    {
        name: 'lower-dot',
        getLabel: (idx) => (idx < 26 ? `${String.fromCharCode(97 + idx)}.` : null),
    },
    {
        name: 'roman-lower-wrapped',
        getLabel: (idx) => (idx < ROMAN_LOWER.length ? `(${ROMAN_LOWER[idx]})` : null),
    },
    {
        name: 'roman-lower-paren',
        getLabel: (idx) => (idx < ROMAN_LOWER.length ? `${ROMAN_LOWER[idx]})` : null),
    },
    {
        name: 'roman-upper-dot',
        getLabel: (idx) => (idx < ROMAN_UPPER.length ? `${ROMAN_UPPER[idx]}.` : null),
    },
];

function escapeRegex(str) {
    return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * Find the next occurrence of `label` starting from `fromIndex` at a valid word/punctuation boundary.
 */
function findMarker(text, label, fromIndex) {
    const escaped = escapeRegex(label);
    const regex = new RegExp(`(?:^|[\\s.:;?!,\\-])${escaped}\\s+`, 'g');
    regex.lastIndex = fromIndex;

    const match = regex.exec(text);
    if (!match) return null;

    const fullMatch = match[0];
    const labelOffset = fullMatch.indexOf(label);
    const markerStart = match.index + labelOffset;
    const contentStart = match.index + fullMatch.length;

    return {
        label,
        markerStart,
        contentStart,
    };
}

/**
 * Separate a concluding question/sentence from the last list item if they were merged inline.
 */
function splitConcludingText(lastItemText) {
    const trimmed = lastItemText.trim();
    if (!trimmed) return [trimmed, ''];

    // 1. Explicit double newline
    const dblNl = trimmed.indexOf('\n\n');
    if (dblNl !== -1) {
        return [trimmed.slice(0, dblNl).trim(), trimmed.slice(dblNl + 2).trim()];
    }

    // 2. Single newline followed by uppercase or token
    const singleNlMatch = /\n+(?=[A-Z@@])/.exec(trimmed);
    if (singleNlMatch) {
        return [
            trimmed.slice(0, singleNlMatch.index).trim(),
            trimmed.slice(singleNlMatch.index).trim(),
        ];
    }

    // 3. Sentence punctuation (. ? !) followed by uppercase or token (excluding abbreviations)
    const punctRegex = /([.?!])\s+(?=[A-Z]|@@TOK_)/g;
    let punctMatch;
    while ((punctMatch = punctRegex.exec(trimmed)) !== null) {
        const before = trimmed.slice(0, punctMatch.index + 1);
        if (!ABBREVIATION_END_REGEX.test(before)) {
            return [before.trim(), trimmed.slice(punctMatch.index + punctMatch[0].length).trim()];
        }
    }

    // 4. Inline concluding Indonesian question starter without period
    const starterSearchRegex = new RegExp(STARTER_REGEX.source, 'g');
    let starterMatch;
    while ((starterMatch = starterSearchRegex.exec(trimmed)) !== null) {
        if (starterMatch.index === 0) continue;
        const candidateItem = trimmed.slice(0, starterMatch.index).trim();
        const candidateOutro = trimmed.slice(starterMatch.index).trim();
        if (candidateItem.length > 0 && CONCLUDING_HINT_REGEX.test(candidateOutro)) {
            return [candidateItem, candidateOutro];
        }
    }

    return [trimmed, ''];
}

/**
 * Find the earliest valid sequential list (>= 2 consecutive items) in `text`.
 */
function findEarliestList(text) {
    let bestMatch = null;

    for (const style of LIST_STYLES) {
        const label1 = style.getLabel(0);
        const label2 = style.getLabel(1);
        if (!label1 || !label2) continue;

        let searchFrom = 0;
        while (searchFrom < text.length) {
            const first = findMarker(text, label1, searchFrom);
            if (!first) break;

            const second = findMarker(text, label2, first.contentStart);
            if (second) {
                // Collect all consecutive items for this style
                const markers = [first, second];
                let idx = 2;
                while (idx < 26) {
                    const nextLabel = style.getLabel(idx);
                    if (!nextLabel) break;
                    const prev = markers[markers.length - 1];
                    const next = findMarker(text, nextLabel, prev.contentStart);
                    if (!next) break;
                    markers.push(next);
                    idx++;
                }

                if (!bestMatch || first.markerStart < bestMatch.markers[0].markerStart) {
                    bestMatch = { style, markers };
                }
                break;
            }

            searchFrom = first.contentStart;
        }
    }

    return bestMatch;
}

/**
 * Parse plain (token-protected) text into structured paragraph & list blocks.
 * @param {string} rawText
 * @returns {Array<{ type: 'paragraph', content: string } | { type: 'list', items: Array<{ marker: string, content: string }> }>}
 */
export function parseStructuredBlocks(rawText) {
    if (!rawText || typeof rawText !== 'string') return [];

    const normalized = rawText.replace(/\r\n/g, '\n').trim();
    if (!normalized) return [];

    const blocks = [];
    let remaining = normalized;

    while (remaining.length > 0) {
        const found = findEarliestList(remaining);

        if (!found) {
            const paras = remaining.split(/\n{2,}/);
            for (const p of paras) {
                const clean = p.trim();
                if (clean) {
                    blocks.push({ type: 'paragraph', content: clean });
                }
            }
            break;
        }

        const { markers } = found;
        const intro = remaining.slice(0, markers[0].markerStart).trim();
        if (intro) {
            const introParas = intro.split(/\n{2,}/);
            for (const p of introParas) {
                const clean = p.trim();
                if (clean) {
                    blocks.push({ type: 'paragraph', content: clean });
                }
            }
        }

        const items = [];
        let outro = '';

        for (let i = 0; i < markers.length; i++) {
            const current = markers[i];
            const endPos = i < markers.length - 1 ? markers[i + 1].markerStart : remaining.length;
            const rawItemContent = remaining.slice(current.contentStart, endPos);

            if (i === markers.length - 1) {
                const [itemText, trailingText] = splitConcludingText(rawItemContent);
                items.push({
                    marker: current.label,
                    content: itemText,
                });
                outro = trailingText;
            } else {
                items.push({
                    marker: current.label,
                    content: rawItemContent.trim(),
                });
            }
        }

        blocks.push({ type: 'list', items });
        remaining = outro;
    }

    return blocks;
}
