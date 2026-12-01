/**
 * Optional Vite plugin for Element Flow (development only).
 *
 * Adds data-ef-src="file:line" to HTML tags in .vue, .jsx and .tsx files,
 * so Alt+click / Alt+Shift+click know the EXACT line of every element.
 *
 *   // vite.config.js
 *   import elementFlow from './vendor/xsamratx/laravel-element-flow/resources/js/vite-plugin.js';
 *   export default defineConfig({ plugins: [elementFlow(), laravel(...), vue()] });
 *
 * Put it BEFORE vue() / react(). It does nothing in production builds.
 */

const TAGS = 'a|button|input|select|textarea|form|label|img|div|span|p|li|ul|ol|tr|td|th|table|section|article|nav|header|footer|main|aside|h[1-6]|option|summary|details|i|svg';

/** Line number (1-based) of a character offset. */
function lineAt(code, offset) {
    let line = 1;
    for (let i = 0; i < offset; i++) if (code.charCodeAt(i) === 10) line++;
    return line;
}

/** Insert ` data-ef-src="file:line"` right after the tag name of each match. */
function insertAttributes(code, matches, file) {
    let out = code;
    for (const m of matches.reverse()) {
        const at = m.index + m.prefixLength + 1 + m.tag.length; // after "<tag"
        out = out.slice(0, at) + ` data-ef-src="${file}:${lineAt(code, at)}"` + out.slice(at);
    }
    return out;
}

/** Vue: only tags inside the <template> block. */
export function annotateVue(code, file) {
    const start = code.indexOf('<template');
    const end = code.lastIndexOf('</template>');
    if (start === -1 || end === -1) return code;

    const regex = new RegExp(`(^[ \\t]*|>|\\s)<(${TAGS})(?=[\\s>/])`, 'gmi');
    const matches = [];
    let m;
    // Skip the opening <template ...> line itself.
    regex.lastIndex = code.indexOf('>', start) + 1;
    while ((m = regex.exec(code)) && m.index < end) {
        matches.push({ index: m.index, prefixLength: m[1].length, tag: m[2] });
    }
    return insertAttributes(code, matches, file);
}

/**
 * JSX/TSX: only lowercase HTML tags in a JSX position (after "(", ">", "}", "return", "=", "?", ":", "&&", "||" or a new line).
 * This avoids touching strings like '<div>' and TypeScript generics.
 */
export function annotateJsx(code, file) {
    const regex = new RegExp(`((?:^|[(>}=?:,]|&&|\\|\\||\\breturn)\\s*)<(${TAGS})(?=[\\s>/])`, 'gm');
    const matches = [];
    let m;
    while ((m = regex.exec(code))) {
        matches.push({ index: m.index, prefixLength: m[1].length, tag: m[2] });
    }
    return insertAttributes(code, matches, file);
}

export default function elementFlow() {
    return {
        name: 'element-flow',
        enforce: 'pre',
        apply: 'serve', // development server only, never in "vite build"
        transform(code, id) {
            if (id.includes('?')) return null; // Vue sub-blocks (style/script) and other virtual modules
            const file = id;
            if (file.includes('/node_modules/')) return null;
            if (file.endsWith('.vue')) return { code: annotateVue(code, file), map: null };
            if (/\.(jsx|tsx)$/.test(file)) return { code: annotateJsx(code, file), map: null };
            return null;
        },
    };
}
