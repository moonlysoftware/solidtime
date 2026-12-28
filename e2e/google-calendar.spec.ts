import { expect, test } from '../playwright/fixtures';
import { PLAYWRIGHT_BASE_URL } from '../playwright/config';
import type { Page } from '@playwright/test';

test.use({ timezoneId: 'UTC' });

/** Fakes the backend, so that the tests do not need a Google account. */
async function mockGoogleCalendar(page: Page) {
    const today = new Date().toISOString().slice(0, 10);
    const handled: { event_id: string; time_entry_id: string | null }[] = [];
    await page.route('**/google-calendar/events?*', (route) =>
        route.fulfill({
            json: {
                status: 'connected',
                data: [
                    {
                        id: 'event-1',
                        title: 'Sprint planning',
                        start: `${today}T09:00:00Z`,
                        end: `${today}T11:00:00Z`,
                    },
                ].filter((event) => !handled.some((item) => item.event_id === event.id)),
            },
        })
    );
    await page.route('**/google-calendar/handled-events', async (route) => {
        handled.push(route.request().postDataJSON());
        await route.fulfill({ status: 204 });
    });
    return handled;
}

test('adding an event opens the prefilled modal before anything is saved', async ({ page }) => {
    const handled = await mockGoogleCalendar(page);
    await page.goto(PLAYWRIGHT_BASE_URL + '/calendar');
    const suggestion = page.getByTestId('calendar_suggestion');
    await expect(suggestion).toContainText('Sprint planning');

    // Only opening or dismissing, there is no button to add it directly
    await suggestion.hover();
    await expect(suggestion.getByTestId('calendar_suggestion_dismiss')).toBeVisible();
    await expect(suggestion.getByTestId('calendar_suggestion_accept')).toHaveCount(0);
    await suggestion.click();
    const dialog = page.getByRole('dialog');
    await expect(dialog.getByLabel('Description')).toHaveValue('Sprint planning');
    expect(handled).toHaveLength(0);

    const [response] = await Promise.all([
        page.waitForResponse(
            (res) => res.url().includes('/time-entries') && res.request().method() === 'POST'
        ),
        dialog.getByRole('button', { name: 'Create Time Entry' }).click(),
    ]);
    const timeEntry = (await response.json()).data;
    expect(timeEntry.description).toBe('Sprint planning');
    expect(timeEntry.start).toMatch(/T09:00:00Z$/);
    expect(timeEntry.end).toMatch(/T11:00:00Z$/);

    await expect(suggestion).toHaveCount(0);
    expect(handled).toEqual([{ event_id: 'event-1', time_entry_id: timeEntry.id }]);
});

test('closing the modal keeps the event as a suggestion', async ({ page }) => {
    const handled = await mockGoogleCalendar(page);
    await page.goto(PLAYWRIGHT_BASE_URL + '/calendar');
    const suggestion = page.getByTestId('calendar_suggestion');
    await suggestion.click();
    await expect(page.getByRole('dialog').getByLabel('Description')).toHaveValue('Sprint planning');
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(suggestion).toBeVisible();
    expect(handled).toHaveLength(0);
});

test('a dismissed event is no longer suggested', async ({ page }) => {
    const handled = await mockGoogleCalendar(page);
    await page.goto(PLAYWRIGHT_BASE_URL + '/calendar');
    const suggestion = page.getByTestId('calendar_suggestion');
    await suggestion.hover();
    await suggestion.getByTestId('calendar_suggestion_dismiss').click();
    await expect(suggestion).toHaveCount(0);
    expect(handled).toEqual([{ event_id: 'event-1', time_entry_id: null }]);
});
