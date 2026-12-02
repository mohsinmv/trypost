<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { IconLoader2 } from '@tabler/icons-vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { toast } from 'vue-sonner';

import { store as storePlannedChannel } from '@/actions/App/Http/Controllers/App/PlannedChannelController';
import InputError from '@/components/InputError.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { Button } from '@/components/ui/button';
import { DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { AvailablePlatform } from '@/types/app/social-account';

const props = defineProps<{
    platforms: AvailablePlatform[];
    /** The network to start on (the one clicked when it cannot be connected). */
    initialPlatform?: string;
}>();

const emit = defineEmits<{
    created: [{ accountId: string | null; created: boolean }];
}>();

interface PlannedChannelResponse {
    account_id: string;
    created: boolean;
}

const http = useHttp<
    { platform: string; name: string; username: string },
    PlannedChannelResponse
>({
    platform:
        props.platforms.find(
            (platform) => platform.value === props.initialPlatform,
        )?.value ??
        props.platforms[0]?.value ??
        '',
    name: '',
    username: '',
});

const selectedPlatform = computed(() =>
    props.platforms.find((platform) => platform.value === http.platform),
);

const hasFieldErrors = (): boolean => Object.keys(http.errors).length > 0;

const submit = async (): Promise<void> => {
    if (http.processing) {
        return;
    }

    try {
        const response = await http.post(storePlannedChannel.url());

        if (!response) {
            if (!hasFieldErrors()) {
                toast.error(trans('channels.planned.error'));
            }

            return;
        }

        toast.success(trans('channels.planned.created'));
        emit('created', { accountId: response.account_id, created: true });
    } catch {
        if (!hasFieldErrors()) {
            toast.error(trans('channels.planned.error'));
        }
    }
};
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col">
        <div class="min-h-0 flex-1 overflow-y-auto">
            <div
                class="mx-auto flex w-full max-w-[720px] flex-col gap-8 px-4 pt-2 pb-8 sm:px-6"
            >
                <header class="flex flex-col gap-2 text-center max-sm:px-10">
                    <DialogTitle
                        class="font-sans text-xl leading-tight font-medium text-foreground"
                    >
                        {{ $t('channels.planned.title') }}
                    </DialogTitle>
                    <DialogDescription class="text-sm text-muted-foreground">
                        {{ $t('channels.planned.description') }}
                    </DialogDescription>
                </header>

                <form
                    class="mx-auto flex w-full max-w-[500px] min-w-0 flex-col gap-5 rounded-xl border border-border bg-card p-6"
                    data-testid="planned-channel-form"
                    @submit.prevent="submit"
                >
                    <div class="flex flex-col gap-2">
                        <Label for="planned-channel-network">{{
                            $t('channels.planned.fields.network')
                        }}</Label>
                        <Select v-model="http.platform">
                            <SelectTrigger
                                id="planned-channel-network"
                                class="w-full"
                                data-testid="planned-channel-network"
                            >
                                <SelectValue>
                                    <span
                                        v-if="selectedPlatform"
                                        class="flex items-center gap-2"
                                    >
                                        <PlatformLogo
                                            :platform="selectedPlatform.value"
                                            :size="16"
                                            :title="null"
                                            aria-hidden="true"
                                        />
                                        {{ selectedPlatform.label }}
                                    </span>
                                </SelectValue>
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="platform in platforms"
                                    :key="platform.value"
                                    :value="platform.value"
                                    :data-testid="`planned-channel-network-${platform.value}`"
                                >
                                    <span class="flex items-center gap-2">
                                        <PlatformLogo
                                            :platform="platform.value"
                                            :size="16"
                                            :title="null"
                                            aria-hidden="true"
                                        />
                                        {{ platform.label }}
                                    </span>
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="http.errors.platform" />
                    </div>

                    <div class="flex flex-col gap-2">
                        <Label for="planned-channel-name">{{
                            $t('channels.planned.fields.name')
                        }}</Label>
                        <Input
                            id="planned-channel-name"
                            v-model="http.name"
                            type="text"
                            maxlength="100"
                            required
                            :placeholder="$t('channels.planned.name_placeholder')"
                            :aria-invalid="http.errors.name ? true : undefined"
                            data-testid="planned-channel-name"
                        />
                        <InputError :message="http.errors.name" />
                    </div>

                    <div class="flex flex-col gap-2">
                        <Label for="planned-channel-username">{{
                            $t('channels.planned.fields.username')
                        }}</Label>
                        <Input
                            id="planned-channel-username"
                            v-model="http.username"
                            type="text"
                            maxlength="100"
                            :placeholder="
                                $t('channels.planned.username_placeholder')
                            "
                            :aria-invalid="
                                http.errors.username ? true : undefined
                            "
                            data-testid="planned-channel-username"
                        />
                        <InputError :message="http.errors.username" />
                    </div>

                    <Button
                        type="submit"
                        class="self-end"
                        :disabled="http.processing || http.name.trim() === ''"
                        data-testid="planned-channel-submit"
                    >
                        <IconLoader2
                            v-if="http.processing"
                            class="size-4 animate-spin"
                            aria-hidden="true"
                        />
                        {{ $t('channels.planned.submit') }}
                    </Button>
                </form>
            </div>
        </div>
    </div>
</template>
