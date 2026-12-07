<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { usePreferredReducedMotion } from '@vueuse/core';

import AppearanceTabs from '@/components/AppearanceTabs.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import { useLiteMode } from '@/composables/useLiteMode';
import { type BreadcrumbItem } from '@/types';
import { Gauge, Info, Palette } from 'lucide-vue-next';

import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Appearance settings',
        href: '/settings/appearance',
    },
];

const { isLiteMode, setLiteMode } = useLiteMode();

// When the device asks for reduced motion, animations stay off even with lite mode off.
const reducedMotion = usePreferredReducedMotion();
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head title="Appearance settings" />

        <SettingsLayout>
            <div class="flex flex-col gap-6">
                <div class="rounded-2xl border p-5 md:p-6">
                    <HeadingSmall
                        title="Appearance settings"
                        description="Update your account's appearance settings"
                        :icon="Palette"
                        icon-class="bg-violet-100 text-violet-600 dark:bg-violet-900/40 dark:text-violet-400"
                    />
                    <AppearanceTabs class="mt-5" />
                </div>

                <div class="rounded-2xl border p-5 md:p-6">
                    <HeadingSmall
                        title="Lite mode"
                        description="For slow connections — skips charts, maps, 3D scenes and images, and tones down animations"
                        :icon="Gauge"
                    />

                    <div class="mt-5 flex items-center justify-between gap-4 rounded-xl border px-4 py-3">
                        <div class="min-w-0">
                            <p id="lite-mode-label" class="text-sm font-semibold">Use lite mode</p>
                            <p id="lite-mode-status" class="text-xs text-muted-foreground">
                                {{
                                    isLiteMode
                                        ? 'On — charts, maps and full animations are hidden on every page.'
                                        : 'Off — charts, maps and full animations are shown.'
                                }}
                            </p>
                        </div>
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="isLiteMode"
                            aria-labelledby="lite-mode-label"
                            aria-describedby="lite-mode-status"
                            class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full p-0.5 transition-colors duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                            :class="isLiteMode ? 'bg-blue-600' : 'bg-gray-300 dark:bg-gray-600'"
                            @click="setLiteMode(!isLiteMode)"
                        >
                            <span
                                class="block h-5 w-5 rounded-full bg-white shadow transition-transform duration-200 ease-out motion-reduce:transition-none"
                                :class="isLiteMode ? 'translate-x-5' : 'translate-x-0'"
                            />
                        </button>
                    </div>

                    <p
                        v-if="reducedMotion === 'reduce'"
                        class="mt-3 flex items-start gap-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-950/40 dark:text-amber-300"
                    >
                        <Info class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                        <span>
                            Your device has animations turned off, so pages stay still even with lite mode off. On Windows, turn on
                            <strong>Settings → Accessibility → Visual effects → Animation effects</strong>, then reload this page.
                        </span>
                    </p>
                </div>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
