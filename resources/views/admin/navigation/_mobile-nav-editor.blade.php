{{-- Mobile Bottom Nav editor for one menu: fixed 5 slots, slot 2 always the elevated center button. --}}
<div x-data="{
    slots: {{ \Illuminate\Support\Js::from(array_values($menu['items'])) }},
    iconPaths: {{ \Illuminate\Support\Js::from($mobileNavIconPaths) }},
    armed: null,
    dragFrom: null,
    move(from, to) {
        if (from === null || to < 0 || to >= this.slots.length || from === to) return;
        this.slots.splice(to, 0, this.slots.splice(from, 1)[0]);
    }
}">
    <div class="grid grid-cols-1 lg:grid-cols-5 gap-6">
        {{-- Left: phone preview --}}
        <div class="lg:col-span-2">
            <div class="sticky top-6">
                <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
                    <h3 class="font-bold text-gray-900 dark:text-white text-sm mb-4">Preview</h3>
                    <div class="mx-auto" style="width:200px">
                        <div class="relative bg-gray-900 rounded-3xl border-4 border-gray-700 overflow-hidden shadow-2xl" style="height:380px">
                            <div class="absolute inset-x-0 top-0 h-8 bg-black flex items-center justify-center">
                                <div class="w-16 h-1.5 bg-gray-700 rounded-full"></div>
                            </div>
                            <div class="absolute inset-x-0 top-8 bg-white dark:bg-gray-800 flex items-center justify-center" style="height:calc(100% - 92px)">
                                <span class="text-xs text-gray-300 dark:text-gray-600">Page content</span>
                            </div>
                            <div class="absolute inset-x-0 bottom-0 h-[60px] bg-white border-t border-gray-100 flex items-center px-0" style="padding-bottom:6px">
                                <template x-for="(slot, idx) in slots" :key="idx">
                                    <div class="flex-1 flex flex-col items-center justify-end pb-1" :class="idx === 2 ? 'relative -top-3' : ''">
                                        <template x-if="idx === 2">
                                            <div class="w-11 h-11 rounded-full bg-brand-600 shadow-lg flex items-center justify-center">
                                                <svg class="w-5 h-5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" x-html="iconPaths[slot.icon] || ''"></svg>
                                            </div>
                                        </template>
                                        <template x-if="idx !== 2">
                                            <svg class="w-5 h-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" x-html="iconPaths[slot.icon] || ''"></svg>
                                        </template>
                                        <span class="text-[8px] text-gray-500 mt-0.5 truncate" style="max-width:38px;text-align:center" x-text="slot.label" x-show="idx !== 2"></span>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                    <p class="text-xs text-gray-400 mt-3 text-center">Updates as you edit slots</p>
                </div>
            </div>
        </div>

        {{-- Right: slot editors --}}
        <div class="lg:col-span-3 space-y-4">
            <form method="POST" action="/admin/navigation/mobile-nav">
                @csrf
                <input type="hidden" name="menu_id" value="{{ $menu['id'] }}">
                <div class="space-y-3">
                    <template x-for="(slot, i) in slots" :key="i">
                    <div class="mobile-slot bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5"
                        :class="dragFrom === i && 'opacity-40'"
                        :draggable="armed === i"
                        @dragstart="dragFrom = i; $event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', String(i))"
                        @dragover.prevent="if (dragFrom !== null && dragFrom !== i) { move(dragFrom, i); dragFrom = i; }"
                        @drop.prevent
                        @dragend="dragFrom = null; armed = null">
                        <div class="flex items-center gap-2 mb-4">
                            <div class="cursor-grab active:cursor-grabbing text-gray-300 dark:text-gray-600 hover:text-gray-400 flex-shrink-0" title="Drag to reorder"
                                @mousedown="armed = i" @mouseup="armed = null">
                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="5" r="1.5"/><circle cx="15" cy="5" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="15" cy="19" r="1.5"/></svg>
                            </div>
                            <div class="w-6 h-6 rounded-full bg-gray-100 dark:bg-gray-700 flex items-center justify-center text-xs font-bold text-gray-600 dark:text-gray-300 flex-shrink-0" x-text="i + 1"></div>
                            <span x-show="i === 2" class="text-xs font-semibold px-2 py-0.5 bg-brand-50 dark:bg-brand-900/20 text-brand-600 dark:text-brand-400 rounded-full border border-brand-100 dark:border-brand-800/40">Center (elevated button)</span>
                            <span x-show="i !== 2" class="text-xs font-semibold px-2 py-0.5 bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400 rounded-full" x-text="'Slot ' + (i + 1)"></span>
                            <div class="ml-auto flex gap-0.5">
                                <button type="button" @click="move(i, i - 1)" :disabled="i === 0" title="Move up" class="w-6 h-6 flex items-center justify-center rounded-md text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 hover:text-gray-700 dark:hover:text-gray-200 disabled:opacity-25 disabled:pointer-events-none transition-colors">
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 15l7-7 7 7"/></svg>
                                </button>
                                <button type="button" @click="move(i, i + 1)" :disabled="i === slots.length - 1" title="Move down" class="w-6 h-6 flex items-center justify-center rounded-md text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 hover:text-gray-700 dark:hover:text-gray-200 disabled:opacity-25 disabled:pointer-events-none transition-colors">
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                            </div>
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <div>
                                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400 block mb-1.5">Icon</label>
                                <select x-model="slot.icon" :name="'slots[' + i + '][icon]'" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                                    @foreach($mobileNavIcons as $iconName)
                                    <option value="{{ $iconName }}">{{ ucfirst($iconName) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400 block mb-1.5">Label</label>
                                <input type="text" x-model="slot.label" :name="'slots[' + i + '][label]'" maxlength="30" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                            </div>
                            <div>
                                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400 block mb-1.5">URL</label>
                                <input type="text" x-model="slot.url" :name="'slots[' + i + '][url]'" maxlength="255" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                            </div>
                        </div>
                    </div>
                    </template>
                </div>
                <div class="mt-4">
                    <button class="w-full py-3 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-xl transition-colors">
                        Save Mobile Navigation
                    </button>
                </div>
            </form>

            <div class="flex items-start gap-3 px-4 py-3 bg-blue-50 dark:bg-blue-900/20 border border-blue-100 dark:border-blue-800/40 rounded-xl text-sm text-blue-700 dark:text-blue-400">
                <svg class="w-4 h-4 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Drag the dotted handle (or use the arrows) to reorder, then press <strong>Save</strong>. Slot 3 is always shown as an <strong>elevated circular button</strong>. Set its icon, label, and URL as desired.
                    @if($isActive) Changes take effect immediately on save. @else This menu isn't active yet — <strong>Make active</strong> above to put it live. @endif
                </span>
            </div>
        </div>
    </div>
</div>
