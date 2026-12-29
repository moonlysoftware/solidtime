import { expect, test } from 'vitest';
import { computed, ref } from 'vue';
import { indexBy } from './indexBy';

test('indexBy finds items by key and follows changes of the list', () => {
    const tasks = ref([{ id: 'task-1', name: 'Design' }]);
    const tasksById = computed(() => indexBy(tasks.value, 'id'));
    expect(tasksById.value.get('task-1')?.name).toBe('Design');
    expect(tasksById.value.get('task-2')).toBeUndefined();

    tasks.value = [{ id: 'task-2', name: 'Build' }];
    expect(tasksById.value.get('task-1')).toBeUndefined();
    expect(tasksById.value.get('task-2')?.name).toBe('Build');
});
