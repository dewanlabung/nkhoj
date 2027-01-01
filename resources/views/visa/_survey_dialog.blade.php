@if($form)
<dialog id="dlg-survey" class="m-auto w-[calc(100%-1rem)] max-w-xl max-h-[92vh] rounded-2xl p-0 bg-gray-50 dark:bg-gray-900 backdrop:bg-black/50" aria-labelledby="h-survey">
    <div class="p-3 space-y-3">
        <div class="flex items-center justify-between gap-2"><h2 id="h-survey" class="font-bold text-gray-900 dark:text-white">{{ $form['quiz']->title }}</h2><button type="button" onclick="this.closest('dialog').close()" aria-label="बन्द गर्नुहोस्" class="text-2xl leading-none text-gray-500 px-2">×</button></div>
        @include('visa._survey', ['quiz' => $form['quiz'], 'prefill' => $form['prefill'], 'inDialog' => true])
    </div>
</dialog>
@endif
