<script setup lang="ts">
import MainContainer from '@/packages/ui/src/MainContainer.vue';

defineProps<{
    showMember: boolean;
}>();

// Every row uses these widths, so that the columns line up. The flexible columns start at 0, which
// keeps long names from stretching the columns of a single row.
const columnsWithoutMember =
    '1.25rem minmax(0, 3fr) 5rem 2rem minmax(0, 2.2fr) minmax(0, 1.6fr) minmax(0, 1.2fr) 10rem 4.5rem';
const columnsWithMember =
    '1.25rem minmax(0, 3fr) 5rem 2rem minmax(0, 1.2fr) minmax(0, 2.2fr) minmax(0, 1.6fr) minmax(0, 1.2fr) 10rem 4.5rem';
</script>

<template>
    <div
        role="table"
        aria-label="Time entries"
        :style="{ '--detailed-columns': showMember ? columnsWithMember : columnsWithoutMember }">
        <div
            role="row"
            class="border-b border-row-separator bg-row-heading-background text-xs font-medium text-text-tertiary">
            <MainContainer>
                <div
                    class="grid items-center gap-x-3 py-1.5 [grid-template-columns:var(--detailed-columns)]">
                    <div role="columnheader"><span class="sr-only">Select</span></div>
                    <div role="columnheader">Description</div>
                    <div role="columnheader" class="pr-1.5 text-right">Duration</div>
                    <div role="columnheader"><span class="sr-only">Billable</span></div>
                    <div v-if="showMember" role="columnheader">Member</div>
                    <div role="columnheader" class="pl-1.5">Project</div>
                    <div role="columnheader" class="pl-1.5">Task</div>
                    <div role="columnheader" class="pl-1.5">Tags</div>
                    <div role="columnheader" class="text-center">Time | Date</div>
                    <div role="columnheader"><span class="sr-only">Actions</span></div>
                </div>
            </MainContainer>
        </div>
        <slot></slot>
    </div>
</template>
