{{-- Rising or falling: this week's activity in a topic against the week before. --}}
@if($move === 'up')<span class="text-[10px] font-bold text-green-600" title="Busier than last week">▲ Rising</span>
@elseif($move === 'down')<span class="text-[10px] font-bold text-gray-400" title="Quieter than last week">▼ Slower</span>
@elseif($move === 'new')<span class="text-[10px] font-bold text-orange-600" title="Active again this week">★ New</span>
@endif
