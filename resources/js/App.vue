<script setup>
import ToastContainer from '@/components/ToastContainer.vue';
import { navigationError, navigationLoading } from '@/router';
</script>

<template>
    <div v-if="navigationLoading" class="navigation-progress" aria-hidden="true"><span /></div>
    <p role="status" class="sr-only">{{ navigationLoading ? 'Opening page…' : '' }}</p>
    <div v-if="navigationError" class="fixed bottom-4 inset-x-4 z-[80] mx-auto w-fit rounded-lg tone-danger px-4 py-3">
        <span role="alert">This page couldn’t open.</span>
        <a :href="navigationError" class="ml-2 underline">Try again</a>
    </div>
    <router-view />
    <ToastContainer />
</template>
