import { expect, test } from '../playwright/fixtures';
import { PLAYWRIGHT_BASE_URL } from '../playwright/config';

test('test that quickly clicking a sidebar link does not load the page twice', async ({ page }) => {
    await page.goto(PLAYWRIGHT_BASE_URL + '/goals');
    await page.waitForLoadState('networkidle');

    let pageLoads = 0;
    page.on('request', (request) => {
        if (request.headers()['x-inertia'] && new URL(request.url()).pathname === '/time') {
            pageLoads++;
        }
    });

    // Playwright clicks right after hovering, so within the hover delay of the prefetch
    await page.getByRole('link', { name: 'Time', exact: true }).first().click();
    await expect(page).toHaveURL(/\/time$/);
    await page.getByRole('button', { name: 'No Project' }).click();
    await page.waitForLoadState('networkidle');

    // A second page load would mount the page again and close the dropdown
    await expect(page.getByTestId('client_dropdown_search')).toBeVisible();
    expect(pageLoads).toBe(1);
});
