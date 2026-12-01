<script setup>
import { computed } from 'vue';
import katex from 'katex';
import 'katex/dist/katex.min.css';
import { parseStructuredBlocks } from '@/utils/formatQuestionText';

const props = defineProps({
    text: { type: String, default: '' },
    displayMode: { type: Boolean, default: false },
    structured: { type: Boolean, default: false },
});

function renderInlineAssets(raw) {
    let processedText = raw;

    // 1. Decode HTML-escaped image tags jika ada (misal &lt;img ...&gt;)
    if (processedText.includes('&lt;img')) {
        processedText = processedText.replace(/&lt;img\s+([^&>]+)&gt;/gi, '<img $1>');
    }

    // 2. Dukung format gambar Markdown: ![alt](url)
    processedText = processedText.replace(/!\[([^\]]*)\]\(([^)]+)\)/g, (match, alt, url) => {
        let cleanUrl = (url || '').trim();
        if (!cleanUrl.startsWith('http://') && !cleanUrl.startsWith('https://') && !cleanUrl.startsWith('data:')) {
            const clean = cleanUrl.replace(/^\/+/, '');
            cleanUrl = clean.startsWith('storage/') ? '/' + clean : '/storage/' + clean;
        }
        return `<img src="${cleanUrl}" alt="${alt || 'Gambar'}" class="max-h-80 w-auto max-w-full rounded-2xl border border-border/80 object-contain my-3 shadow-sm block" loading="lazy" />`;
    });

    // 3. Normalisasi path src tag <img> agar selalu mengarah ke /storage/ jika relatif
    processedText = processedText.replace(/<img([^>]+)src=["']([^"']+)["']([^>]*)>/gi, (match, before, src, after) => {
        let newSrc = (src || '').trim();
        if (!newSrc.startsWith('http://') && !newSrc.startsWith('https://') && !newSrc.startsWith('data:')) {
            const clean = newSrc.replace(/^\/+/, '');
            newSrc = clean.startsWith('storage/') ? '/' + clean : '/storage/' + clean;
        }
        return `<img${before}src="${newSrc}" class="max-h-80 w-auto max-w-full rounded-2xl border border-border/80 object-contain my-3 shadow-sm block"${after}>`;
    });

    return processedText;
}

function renderKatex(processedText) {
    // Handle $$...$$ (display math) first before $...$
    processedText = processedText.replace(/\$\$([^$]+)\$\$/g, (match, formula) => {
        try {
            return katex.renderToString(formula, {
                displayMode: true,
                throwOnError: false,
            });
        } catch (e) {
            return match;
        }
    });

    // Handle $...$ (inline math)
    processedText = processedText.replace(/\$([^$]+)\$/g, (match, formula) => {
        try {
            return katex.renderToString(formula, {
                displayMode: false,
                throwOnError: false,
            });
        } catch (e) {
            return match;
        }
    });

    // Handle \(...\) (inline math)
    processedText = processedText.replace(/\\\((.+?)\\\)/g, (match, formula) => {
        try {
            return katex.renderToString(formula, {
                displayMode: false,
                throwOnError: false,
            });
        } catch (e) {
            return match;
        }
    });

    // Handle \[...\] (display math)
    processedText = processedText.replace(/\\\[(.+?)\\\]/g, (match, formula) => {
        try {
            return katex.renderToString(formula, {
                displayMode: true,
                throwOnError: false,
            });
        } catch (e) {
            return match;
        }
    });

    return processedText;
}

function tokenizeProtectedSegments(text) {
    const tokens = [];
    const pushToken = (rendered) => {
        const key = `@@TOK_${tokens.length}@@`;
        tokens.push({ key, value: rendered });
        return key;
    };

    let out = renderInlineAssets(text);

    // Protect HTML tags (e.g. <img>, <br>, etc.)
    out = out.replace(/<[^>]+>/g, (match) => pushToken(match));

    // Protect math formulas (render to KaTeX now and store as tokens)
    out = out.replace(/\$\$([^$]+)\$\$/g, (match, formula) => {
        try {
            return pushToken(katex.renderToString(formula, { displayMode: true, throwOnError: false }));
        } catch (e) {
            return pushToken(match);
        }
    });
    out = out.replace(/\$([^$]+)\$/g, (match, formula) => {
        try {
            return pushToken(katex.renderToString(formula, { displayMode: false, throwOnError: false }));
        } catch (e) {
            return pushToken(match);
        }
    });
    out = out.replace(/\\\[(.+?)\\\]/g, (match, formula) => {
        try {
            return pushToken(katex.renderToString(formula, { displayMode: true, throwOnError: false }));
        } catch (e) {
            return pushToken(match);
        }
    });
    out = out.replace(/\\\((.+?)\\\)/g, (match, formula) => {
        try {
            return pushToken(katex.renderToString(formula, { displayMode: false, throwOnError: false }));
        } catch (e) {
            return pushToken(match);
        }
    });

    return { tokenizedText: out, tokens };
}

function restoreTokens(html, tokens) {
    let result = html;
    for (const { key, value } of tokens) {
        result = result.split(key).join(value);
    }
    return result;
}

const structuredBlocks = computed(() => {
    if (!props.structured || !props.text) return null;

    try {
        const { tokenizedText, tokens } = tokenizeProtectedSegments(props.text);
        const blocks = parseStructuredBlocks(tokenizedText);

        return blocks.map((block) => {
            if (block.type === 'paragraph') {
                const withBreaks = block.content.replace(/\n/g, '<br />');
                return {
                    type: 'paragraph',
                    html: restoreTokens(withBreaks, tokens),
                };
            }

            return {
                type: 'list',
                items: block.items.map((item) => ({
                    marker: item.marker,
                    html: restoreTokens(item.content.replace(/\n/g, '<br />'), tokens),
                })),
            };
        });
    } catch (e) {
        return null;
    }
});

const renderedHtml = computed(() => {
    if (!props.text || props.structured) return '';

    try {
        let processedText = renderKatex(props.text);
        processedText = renderInlineAssets(processedText);
        return processedText;
    } catch (e) {
        return props.text;
    }
});
</script>

<template>
    <div v-if="structured && structuredBlocks && structuredBlocks.length > 0" class="math-renderer math-renderer--structured space-y-3">
        <template v-for="(block, bIdx) in structuredBlocks" :key="bIdx">
            <p v-if="block.type === 'paragraph'" v-html="block.html" class="leading-relaxed"></p>
            <div v-else-if="block.type === 'list'" class="my-2.5 space-y-2 rounded-2xl border border-border/70 bg-muted/30 p-3.5 sm:p-4">
                <div
                    v-for="(item, iIdx) in block.items"
                    :key="iIdx"
                    class="flex items-start gap-2.5 leading-relaxed"
                >
                    <span class="mt-0.5 inline-flex min-w-[1.85rem] shrink-0 items-center justify-center rounded-lg bg-primary/10 px-2 py-0.5 text-xs font-bold text-primary">
                        {{ item.marker }}
                    </span>
                    <div class="min-w-0 flex-1" v-html="item.html"></div>
                </div>
            </div>
        </template>
    </div>
    <span v-else v-html="renderedHtml" class="math-renderer"></span>
</template>

<style scoped>
.math-renderer {
    display: inline;
}

.math-renderer--structured {
    display: block;
}

.math-renderer :deep(.katex) {
    font-size: 1.08em;
}

.math-renderer :deep(.katex-display) {
    margin: 0.5em 0;
    text-align: center;
    overflow-x: auto;
    overflow-y: hidden;
    max-width: 100%;
    padding-bottom: 0.25rem;
}
</style>
