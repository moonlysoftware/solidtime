import { expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { createTaskViaApi } from './api';
import type { TestContext } from './api';

const DEFAULT_TASK_NAME = 'General work';

/**
 * Adds a task to a new project. Without a task a project cannot be picked in the
 * project/task dropdown.
 */
export async function withTask<T extends { id: string }>(
    ctx: TestContext,
    projectPromise: Promise<T>
): Promise<T> {
    const project = await projectPromise;
    await createTaskViaApi(ctx, { name: DEFAULT_TASK_NAME, project_id: project.id });
    return project;
}

/**
 * Picks a task in the opened project/task dropdown: clicking the project opens its tasks.
 */
export async function pickProjectTask(
    page: Page,
    projectName: string,
    taskName = DEFAULT_TASK_NAME
) {
    await page.getByRole('option', { name: projectName }).click();
    await page.locator('[data-task-id]').filter({ hasText: taskName }).click();
    // The closing dropdown stays in the page while it animates out, so wait before the next one opens
    await expect(page.getByTestId('client_dropdown_search')).toHaveCount(0);
}
