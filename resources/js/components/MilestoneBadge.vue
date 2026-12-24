<script setup>
import { BookOpen, CalendarDays, Check, Clock, Compass, GraduationCap, Layers, Library, PenLine, Timer, Trophy } from 'lucide-vue-next';

defineProps({ item: { type: Object, required: true } });
const icons = { book: BookOpen, calendar: CalendarDays, check: Check, clock: Clock,
    compass: Compass, exam: GraduationCap, cards: Layers, library: Library, pen: PenLine, timer: Timer, trophy: Trophy };
</script>

<template>
    <span class="milestone-badge" :class="'tone-' + item.tone" aria-hidden="true">
        <component :is="icons[item.icon] ?? Trophy" class="size-4" />
    </span>
</template>
