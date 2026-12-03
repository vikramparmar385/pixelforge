<script setup lang="ts">
import { Head, useForm, usePoll } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Generation = {
    id: number;
    status: 'pending' | 'queued' | 'processing' | 'succeeded' | 'failed';
    prompt: string;
    size: string;
    quality: string;
    reference_image_count: number;
    estimate: string;
    charged: string | null;
    charged_exact: string | null;
    image_url: string | null;
    image_expired: boolean;
    error_code: string | null;
    error_message: string | null;
    created_at: string;
};

defineProps<{
    generations: Generation[];
    sizes: string[];
    qualities: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Generations', href: '/generations' }],
    },
});

// Refresh the list every few seconds so statuses update live.
usePoll(3000, { only: ['generations'] });

const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    referenceImagesText: '', // one URL per line
});

const referenceImages = computed(() =>
    form.referenceImagesText
        .split('\n')
        .map((line) => line.trim())
        .filter((line) => line !== ''),
);

// Laravel reports errors per array item (reference_images.0, ...); show the first.
const referenceImagesError = computed(() => {
    const errors = form.errors as Record<string, string>;
    const key = Object.keys(errors).find((k) =>
        k.startsWith('reference_images'),
    );

    return key ? errors[key] : undefined;
});

function submit() {
    form.transform((data) => ({
        prompt: data.prompt,
        size: data.size,
        quality: data.quality,
        reference_images: referenceImages.value,
    })).post('/generations', {
        preserveScroll: true,
        onSuccess: () => form.reset('prompt', 'referenceImagesText'),
    });
}

// Price estimate, calculated by the server so the maths lives in one place.
const estimate = ref<{ min: string; max: string } | null>(null);
let estimateTimer: ReturnType<typeof setTimeout> | undefined;

async function fetchEstimate() {
    const params = new URLSearchParams({
        // Spread counts Unicode characters, matching PHP's mb_strlen.
        characters: String(Math.min([...form.prompt].length, 4000)),
        size: form.size,
        quality: form.quality,
        images: String(Math.min(referenceImages.value.length, 4)),
    });

    const response = await fetch(`/generations/estimate?${params}`, {
        headers: { Accept: 'application/json' },
    });

    if (response.ok) {
        estimate.value = await response.json();
    }
}

watch(
    () => [form.prompt, form.size, form.quality, referenceImages.value.length],
    () => {
        // Wait until the user pauses typing before asking the server.
        clearTimeout(estimateTimer);
        estimateTimer = setTimeout(fetchEstimate, 300);
    },
    { immediate: true },
);

const statusLabels: Record<Generation['status'], string> = {
    pending: 'Waiting for a slot',
    queued: 'Queued',
    processing: 'Processing',
    succeeded: 'Succeeded',
    failed: 'Failed',
};

function badgeVariant(status: Generation['status']) {
    if (status === 'succeeded') return 'default';
    if (status === 'failed') return 'destructive';

    return 'secondary';
}
</script>

<template>
    <Head title="Generations" />

    <div class="flex flex-col gap-8 p-4">
        <!-- New generation -->
        <form
            class="grid max-w-2xl gap-4 rounded-xl border p-4"
            @submit.prevent="submit"
        >
            <h2 class="text-lg font-semibold">New image</h2>

            <div class="grid gap-2">
                <Label for="prompt">Prompt</Label>
                <textarea
                    id="prompt"
                    v-model="form.prompt"
                    rows="3"
                    maxlength="4000"
                    class="rounded-md border bg-transparent px-3 py-2 text-sm"
                    placeholder="A lighthouse on a cliff at dawn, oil painting"
                />
                <p v-if="form.errors.prompt" class="text-sm text-red-600">
                    {{ form.errors.prompt }}
                </p>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="grid gap-2">
                    <Label for="size">Size</Label>
                    <select
                        id="size"
                        v-model="form.size"
                        class="h-9 rounded-md border bg-transparent px-3 text-sm"
                    >
                        <option v-for="size in sizes" :key="size" :value="size">
                            {{ size }}
                        </option>
                    </select>
                </div>

                <div class="grid gap-2">
                    <Label for="quality">Quality</Label>
                    <select
                        id="quality"
                        v-model="form.quality"
                        class="h-9 rounded-md border bg-transparent px-3 text-sm"
                    >
                        <option
                            v-for="quality in qualities"
                            :key="quality"
                            :value="quality"
                        >
                            {{ quality }}
                        </option>
                    </select>
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="reference-images">
                    Reference image URLs (optional, one per line, up to 4)
                </Label>
                <textarea
                    id="reference-images"
                    v-model="form.referenceImagesText"
                    rows="2"
                    class="rounded-md border bg-transparent px-3 py-2 text-sm"
                    placeholder="https://example.com/reference.png"
                />
                <p v-if="referenceImagesError" class="text-sm text-red-600">
                    {{ referenceImagesError }}
                </p>
            </div>

            <div class="flex items-center justify-between gap-4">
                <p class="text-sm text-muted-foreground">
                    <template v-if="estimate">
                        Estimated cost:
                        <span class="font-medium text-foreground">
                            {{ estimate.min }} – {{ estimate.max }}
                        </span>
                        <br />
                        You pay the actual cost once it finishes. Failed images
                        are free.
                    </template>
                </p>
                <Button type="submit" :disabled="form.processing">
                    Generate
                </Button>
            </div>
        </form>

        <!-- History -->
        <section class="grid gap-4">
            <h2 class="text-lg font-semibold">Your images</h2>

            <p
                v-if="generations.length === 0"
                class="text-sm text-muted-foreground"
            >
                Nothing yet. Write a prompt above to create your first image.
            </p>

            <div
                v-for="generation in generations"
                :key="generation.id"
                class="flex flex-col gap-4 rounded-xl border p-4 sm:flex-row"
            >
                <!-- Full width on phones, 192px square beside the details on wider screens. -->
                <div
                    class="flex aspect-square w-full shrink-0 items-center justify-center overflow-hidden rounded-md bg-muted text-center text-xs text-muted-foreground sm:size-48"
                >
                    <!-- Click to open the full-size image in a new tab. -->
                    <a
                        v-if="generation.image_url && !generation.image_expired"
                        :href="generation.image_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="size-full"
                        title="Open full size"
                    >
                        <img
                            :src="generation.image_url"
                            :alt="generation.prompt"
                            class="size-full object-cover transition-opacity hover:opacity-90"
                        />
                    </a>
                    <span v-else-if="generation.status === 'succeeded'">
                        Image link expired
                    </span>
                    <span v-else-if="generation.status !== 'failed'">
                        Working…
                    </span>
                </div>

                <div class="grid min-w-0 flex-1 content-start gap-1 text-sm">
                    <div class="flex items-center gap-2">
                        <Badge :variant="badgeVariant(generation.status)">
                            {{ statusLabels[generation.status] }}
                        </Badge>
                        <span class="text-muted-foreground">
                            {{ generation.size }} · {{ generation.quality }}
                            <template v-if="generation.reference_image_count">
                                · {{ generation.reference_image_count }}
                                reference image(s)
                            </template>
                        </span>
                    </div>

                    <p class="truncate">{{ generation.prompt }}</p>

                    <p class="text-muted-foreground">
                        Estimate: {{ generation.estimate }}
                        <template v-if="generation.charged">
                            · Charged:
                            <span
                                class="font-medium text-foreground"
                                :title="`Exact: $${generation.charged_exact}`"
                            >
                                {{ generation.charged }}
                            </span>
                        </template>
                        <template v-else-if="generation.status === 'failed'">
                            · Not charged
                        </template>
                    </p>

                    <p v-if="generation.error_message" class="text-red-600">
                        {{ generation.error_message }}
                    </p>
                </div>
            </div>
        </section>
    </div>
</template>
