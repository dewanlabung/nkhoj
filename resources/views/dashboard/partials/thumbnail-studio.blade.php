{{-- Draws a 1200×630 thumbnail in the browser, which shapes Nepali and Korean correctly, and puts it in the upload box. --}}
@php
    $studioAi = in_array(auth()->user()?->role, ['admin', 'editor'], true)
        && !empty(app(\App\Services\SiteSettingsService::class)->get()['gemini_api_key'])
        && (app(\App\Services\SiteSettingsService::class)->get()['ai_thumbnail_daily_limit'] ?? 10) > 0;
@endphp
<script>
window.thumbnailStudio = function () {
    const W = 1200, H = 630;
    const FONT = '"Noto Sans Devanagari","Mukta","Noto Sans KR","Apple SD Gothic Neo","Malgun Gothic",system-ui,sans-serif';
    const segment = window.Intl && Intl.Segmenter ? new Intl.Segmenter() : null;
    const letters = text => segment ? Array.from(segment.segment(text), s => s.segment) : Array.from(text);

    function lines(ctx, text, width) {
        const out = [];
        let line = '';
        for (const word of text.trim().split(/\s+/)) {
            const next = line ? line + ' ' + word : word;
            if (ctx.measureText(next).width <= width) { line = next; continue; }
            if (line) out.push(line);
            line = '';
            for (const letter of letters(word)) {
                if (line && ctx.measureText(line + letter).width > width) { out.push(line); line = letter; }
                else line += letter;
            }
        }
        if (line) out.push(line);
        return out;
    }

    // The largest size at which the headline fits; very long ones end with an ellipsis.
    function headline(ctx, text, x, bottom, width, maxLines, color, size = 76) {
        let rows;
        for (; size >= 40; size -= 4) {
            ctx.font = `800 ${size}px ${FONT}`;
            rows = lines(ctx, text || ' ', width);
            if (rows.length <= maxLines) break;
        }
        size = Math.max(size, 40);
        if (rows.length > maxLines) { rows = rows.slice(0, maxLines); rows[maxLines - 1] = letters(rows[maxLines - 1]).slice(0, -2).join('') + '…'; }
        ctx.fillStyle = color;
        ctx.textBaseline = 'alphabetic';
        rows.forEach((row, i) => ctx.fillText(row, x, bottom - (rows.length - 1 - i) * size * 1.4));
    }

    function pill(ctx, text, x, y, fill, color) {
        if (!text) return;
        ctx.font = `700 30px ${FONT}`;
        ctx.fillStyle = fill;
        ctx.beginPath();
        ctx.roundRect ? ctx.roundRect(x, y, ctx.measureText(text).width + 48, 60, 30) : ctx.rect(x, y, ctx.measureText(text).width + 48, 60);
        ctx.fill();
        ctx.fillStyle = color;
        ctx.textBaseline = 'middle';
        ctx.fillText(text, x + 24, y + 32);
    }

    function brand(ctx, color) {
        ctx.font = `800 30px ${FONT}`;
        ctx.fillStyle = color;
        ctx.textBaseline = 'alphabetic';
        ctx.textAlign = 'right';
        ctx.fillText('NKHOJ', W - 64, H - 48);
        ctx.textAlign = 'left';
    }

    function backdrop(ctx, s, shade) {
        if (s.photo) {
            const scale = Math.max(W / s.photo.width, H / s.photo.height);
            ctx.drawImage(s.photo, (W - s.photo.width * scale) / 2, (H - s.photo.height * scale) / 2, s.photo.width * scale, s.photo.height * scale);
            const fade = ctx.createLinearGradient(0, 0, 0, H);
            fade.addColorStop(0, 'rgba(0,0,0,.25)');
            fade.addColorStop(1, 'rgba(0,0,0,.85)');
            ctx.fillStyle = fade;
        } else {
            const fade = ctx.createLinearGradient(0, 0, W, H);
            fade.addColorStop(0, shade);
            fade.addColorStop(1, '#0f172a');
            ctx.fillStyle = fade;
        }
        ctx.fillRect(0, 0, W, H);
    }

    const styles = {
        bold(ctx, s) {
            backdrop(ctx, s, s.color);
            if (!s.photo) {
                ctx.fillStyle = 'rgba(255,255,255,.08)';
                for (const [x, y, r] of [[1080, 90, 210], [980, 590, 130]]) { ctx.beginPath(); ctx.arc(x, y, r, 0, 7); ctx.fill(); }
            }
            pill(ctx, s.label, 64, 56, '#ffffff', '#111827');
            headline(ctx, s.title, 64, H - 120, W - 128, 3, '#ffffff');
            brand(ctx, 'rgba(255,255,255,.75)');
        },
        news(ctx, s) {
            backdrop(ctx, s, '#1f2937');
            ctx.fillStyle = s.color;
            ctx.fillRect(0, 0, 18, H);
            ctx.fillRect(0, H - 100, W, 100);
            pill(ctx, s.label, 64, 56, s.color, '#ffffff');
            headline(ctx, s.title, 64, H - 150, W - 128, 3, '#ffffff');
            ctx.font = `600 28px ${FONT}`;
            ctx.fillStyle = '#ffffff';
            ctx.textBaseline = 'alphabetic';
            ctx.fillText(new Date().toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' }), 64, H - 40);
            brand(ctx, '#ffffff');
        },
        notice(ctx, s) {
            backdrop(ctx, s, s.color);
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(48, 48, W - 96, H - 96);
            ctx.fillStyle = s.color;
            ctx.fillRect(48, 48, W - 96, 108);
            ctx.font = `800 40px ${FONT}`;
            ctx.fillStyle = '#ffffff';
            ctx.textBaseline = 'middle';
            ctx.fillText((s.icon ? s.icon + '  ' : '') + (s.label || 'Notice'), 92, 104);
            headline(ctx, s.title, 92, H - 140, W - 184, 3, '#111827', 68);
            ctx.font = `800 30px ${FONT}`;
            ctx.fillStyle = s.color;
            ctx.textBaseline = 'alphabetic';
            ctx.textAlign = 'right';
            ctx.fillText('NKHOJ', W - 92, H - 76);
            ctx.textAlign = 'left';
        },
        card(ctx, s) {
            backdrop(ctx, s, s.color);
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.font = `150px ${FONT}`;
            ctx.fillStyle = '#ffffff';
            ctx.fillText(s.icon, W - 180, 170);
            ctx.textAlign = 'left';
            pill(ctx, s.label, 64, 56, 'rgba(255,255,255,.18)', '#ffffff');
            headline(ctx, s.title, 64, H - 120, 860, 3, '#ffffff');
            brand(ctx, 'rgba(255,255,255,.75)');
        },
    };

    return {
        open: false, busy: false, error: '', note: '', style: 'bold', color: '#4f46e5', icon: '📢', title: '', label: '', photo: null,
        styleNames: { bold: 'Bold', news: 'News', notice: 'Official notice', card: 'Icon card' },
        colors: ['#4f46e5', '#0369a1', '#047857', '#b45309', '#b91c1c', '#7e22ce', '#be185d'],
        icons: ['📢', '🛂', '💼', '📝', '🎓', '💰', '⚠️', '🇰🇷', '🇳🇵'],

        show() {
            const form = this.$root.closest('form');
            this.title = this.title || form.querySelector('[name=title]')?.value || '';
            const topic = form.querySelector('[name=category_id]');
            this.label = this.label || (topic && topic.value ? topic.options[topic.selectedIndex].text.replace(/^[^\p{L}\p{N}]+/u, '').trim() : '');
            this.open = true;
            this.$nextTick(() => this.draw());
        },
        async draw() {
            await document.fonts?.ready;
            const canvas = this.$refs.canvas, ctx = canvas.getContext('2d');
            ctx.clearRect(0, 0, W, H);
            ctx.textAlign = 'left';
            styles[this.style](ctx, { title: this.title, label: this.label.trim(), color: this.color, icon: this.icon, photo: this.photo ? Alpine.raw(this.photo) : null });
        },
        load(source) {
            const image = new Image();
            image.onload = () => { this.photo = image; this.draw(); };
            image.onerror = () => { this.error = 'That picture could not be opened.'; };
            image.src = source;
        },
        pick(event) {
            const file = event.target.files[0];
            if (file) this.load(URL.createObjectURL(file));
            event.target.value = '';
        },
        async aiBackground() {
            this.error = this.note = '';
            if (!this.title.trim()) { this.error = 'Write a headline first.'; return; }
            this.busy = true;
            try {
                const response = await fetch('/thumbnails/ai-background', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ title: this.title.slice(0, 200), label: this.label.slice(0, 60) }),
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(data.message || 'The AI picture could not be made.');
                this.note = data.left + ' AI pictures left today.';
                this.load(data.image);
            } catch (e) {
                this.error = e.message;
            }
            this.busy = false;
        },
        file(done) {
            this.$refs.canvas.toBlob(blob => done(new File([blob], 'thumbnail.jpg', { type: 'image/jpeg' })), 'image/jpeg', 0.9);
        },
        apply() {
            this.file(file => {
                const input = this.$root.closest('form').querySelector('input[type=file][name=thumbnail]');
                const list = new DataTransfer();
                list.items.add(file);
                input.files = list.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
                this.open = false;
            });
        },
        download() {
            this.file(file => {
                const link = Object.assign(document.createElement('a'), { href: URL.createObjectURL(file), download: file.name });
                link.click();
                setTimeout(() => URL.revokeObjectURL(link.href), 1000);
            });
        },
    };
};
</script>

<div x-data="thumbnailStudio()">
    <button type="button" @click="show()" class="w-full py-2 text-sm font-semibold rounded-lg border border-brand-300 text-brand-600 dark:text-brand-300 hover:bg-brand-50 dark:hover:bg-gray-700">✨ Design a thumbnail</button>

    <template x-teleport="body">
        <div x-show="open" x-cloak style="display:none" class="fixed inset-0 z-[100] bg-black/60 overflow-y-auto p-3 sm:p-6" @keydown.escape.window="open = false" role="dialog" aria-modal="true" aria-label="Design a thumbnail">
            <div class="mx-auto w-full bg-white dark:bg-gray-800 rounded-2xl p-4 sm:p-5 space-y-3 text-gray-700 dark:text-gray-200" style="max-width:52rem" @click.outside="open = false">
                <div class="flex items-center justify-between">
                    <h3 class="font-bold text-gray-900 dark:text-white">Design a thumbnail</h3>
                    <button type="button" @click="open = false" class="w-8 h-8 text-xl" aria-label="Close">×</button>
                </div>

                <canvas x-ref="canvas" width="1200" height="630" class="w-full h-auto rounded-lg bg-gray-100"></canvas>

                <div class="flex flex-wrap gap-2">
                    <template x-for="(name, key) in styleNames" :key="key">
                        <button type="button" @click="style = key; draw()" x-text="name" :aria-pressed="style === key"
                            :class="style === key ? 'bg-brand-500 text-white border-brand-500' : 'border-gray-200 dark:border-gray-600'" class="px-3 py-1.5 rounded-lg border text-xs font-semibold"></button>
                    </template>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <template x-for="value in colors" :key="value">
                        <button type="button" @click="color = value; draw()" :style="`background:${value}`" :aria-label="`Colour ${value}`" class="w-7 h-7 rounded-full border-2" :class="color === value ? 'border-gray-900 dark:border-white' : 'border-transparent'"></button>
                    </template>
                    <span class="w-2"></span>
                    <template x-for="value in icons" :key="value">
                        <button type="button" x-show="style === 'card' || style === 'notice'" @click="icon = value; draw()" x-text="value" class="w-8 h-8 rounded-lg border text-lg" :class="icon === value ? 'border-brand-500' : 'border-transparent'"></button>
                    </template>
                </div>

                <label class="block text-xs font-semibold">Headline
                    <textarea x-model="title" @input="draw()" rows="2" class="mt-1 w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 rounded-lg px-3 py-2"></textarea>
                </label>
                <label class="block text-xs font-semibold">Small label
                    <input type="text" x-model="label" @input="draw()" @keydown.enter.prevent maxlength="40" class="mt-1 w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 rounded-lg px-3 py-2">
                </label>

                <div class="flex flex-wrap gap-2 text-xs font-semibold">
                    @if($studioAi)
                    <button type="button" @click="aiBackground()" :disabled="busy" class="px-3 py-2 rounded-lg border border-purple-300 text-purple-700 dark:text-purple-300 disabled:opacity-50" x-text="busy ? 'Making picture…' : '🤖 AI background'"></button>
                    @endif
                    <label class="px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600 cursor-pointer">Use my photo<input type="file" accept="image/*" class="sr-only" @change="pick($event)"></label>
                    <button type="button" x-show="photo" @click="photo = null; draw()" class="px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600">Remove picture</button>
                </div>
                <p x-show="error" x-text="error" role="alert" class="text-sm text-red-600"></p>
                <p x-show="note" x-text="note" class="text-xs text-gray-500"></p>

                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" @click="download()" class="px-4 py-2 rounded-lg border border-gray-200 dark:border-gray-600 text-sm">Download</button>
                    <button type="button" @click="apply()" class="px-5 py-2 rounded-lg bg-brand-500 text-white text-sm font-semibold">Use this thumbnail</button>
                </div>
            </div>
        </div>
    </template>
</div>
