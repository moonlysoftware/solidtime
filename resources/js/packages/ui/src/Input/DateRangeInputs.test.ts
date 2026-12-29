import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { computed } from 'vue';
import DateRangeInputs from './DateRangeInputs.vue';

function mountInputs(start: string | null = '2026-12-01', end: string | null = '2026-12-28') {
    const wrapper = mount(DateRangeInputs, {
        props: { start, end },
        global: {
            provide: {
                organization: computed(() => ({ date_format: 'hyphen-separated-dd-mm-yyyy' })),
            },
        },
    });
    const [startInput, endInput] = wrapper.findAll('input');
    return { wrapper, startInput: startInput!, endInput: endInput! };
}

describe('DateRangeInputs', () => {
    it('shows the selected range in the date format of the organization', async () => {
        const { wrapper, startInput, endInput } = mountInputs();
        expect(startInput.element.value).toBe('01-12-2026');
        expect(endInput.element.value).toBe('28-12-2026');

        await wrapper.setProps({ start: '2026-11-05', end: null });
        expect(startInput.element.value).toBe('05-11-2026');
        expect(endInput.element.value).toBe('');
    });

    it('applies the typed dates, also for a single day', async () => {
        const { wrapper, startInput, endInput } = mountInputs();
        await startInput.setValue('5-11-2026');
        await endInput.setValue('5-11-2026');
        await wrapper.find('form').trigger('submit');
        expect(wrapper.emitted('apply')).toEqual([[{ start: '2026-11-05', end: '2026-11-05' }]]);
    });

    it('reports an invalid date and clears the message while typing', async () => {
        const { wrapper, startInput } = mountInputs();
        await startInput.setValue('31-02-2026');
        await wrapper.find('form').trigger('submit');
        expect(wrapper.emitted('apply')).toBeUndefined();
        expect(wrapper.findAll('[role="alert"]').map((error) => error.text())).toEqual([
            'Enter a valid date (DD-MM-YYYY)',
        ]);
        expect(startInput.attributes('aria-invalid')).toBe('true');

        await startInput.setValue('28-02-2026');
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    });

    it('reports an end date before the start date', async () => {
        const { wrapper, startInput, endInput } = mountInputs();
        await startInput.setValue('10-12-2026');
        await endInput.setValue('09-12-2026');
        await wrapper.find('form').trigger('submit');
        expect(wrapper.emitted('apply')).toBeUndefined();
        expect(wrapper.get('[role="alert"]').text()).toBe('The end date is before the start date');
        expect(endInput.attributes('aria-invalid')).toBe('true');
    });
});
