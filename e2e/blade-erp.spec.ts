import { expect, test, type Page } from '@playwright/test';

async function signInAsAdmin(page: Page) {
  await page.goto('/');
  await expect(page.getByRole('button', { name: 'Sign In to ERP' })).toBeVisible();
  await page.getByRole('button', { name: 'Fill credentials' }).click();
  await page.getByRole('button', { name: 'Sign In to ERP' }).click();
  await expect(page.getByRole('navigation', { name: 'Main navigation' })).toBeVisible();
}

test.describe('Infinite Pharma Blade ERP Full Verification', () => {
  test('shows error toast on invalid login, defaults to light mode, and renders Bar, Line & Donut charts', async ({
    page,
  }) => {
    await page.goto('/');
    await expect(page.locator('html')).not.toHaveClass(/dark/);
    await expect(page.getByRole('button', { name: 'Create Account' })).toHaveCount(0);

    await page.getByLabel('Work Email').fill('pharmacist@pharmacy.local');
    await page.getByLabel('Password', { exact: true }).fill('WrongPassword1');
    await page.getByRole('button', { name: 'Sign In to ERP' }).click();
    await expect(page.locator('#auth-error-msg')).toContainText(
      'The provided credentials are incorrect.',
    );

    await page.getByRole('button', { name: 'Fill credentials' }).click();
    await page.getByRole('button', { name: 'Sign In to ERP' }).click();

    await expect(page.getByRole('heading', { name: 'Infinite Pharma' })).toBeVisible();
    await expect(page.getByRole('img', { name: '7-Day Cashflow Bar Chart' })).toBeVisible();
    await expect(page.getByRole('img', { name: '7-Day Sales Line Chart' })).toBeVisible();
    await expect(page.getByRole('img', { name: 'Financial Breakdown Donut Chart' })).toBeVisible();
  });

  test('keeps sidebar visible across every module, toggles theme, and highlights active header tab buttons', async ({
    page,
  }) => {
    await signInAsAdmin(page);

    const sidebar = page.getByRole('navigation', { name: 'Main navigation' });
    await page.getByRole('button', { name: 'Toggle color theme' }).click();
    await expect(page.locator('html')).toHaveClass(/dark/);
    await page.getByRole('button', { name: 'Toggle color theme' }).click();
    await expect(page.locator('html')).not.toHaveClass(/dark/);

    const routes = [
      { label: 'POS Terminal', url: /\/pos$/ },
      { label: 'Sales & Returns', url: /\/sales$/ },
      { label: 'Purchases', url: /\/purchases$/ },
      { label: 'Medicines & Catalog', url: /\/products$/ },
      { label: 'Stock & Batches', url: /\/inventory$/ },
      { label: 'Customers & Suppliers', url: /\/parties$/ },
      { label: 'Accounting & COA', url: /\/accounting$/ },
      { label: 'Business Analytics', url: /\/reports$/ },
      { label: 'Employee Accounts', url: /\/accounts$/ },
      { label: 'Settings', url: /\/settings$/ },
      { label: 'Dashboard', url: /\/$/ },
    ];

    for (const route of routes) {
      await sidebar.getByRole('link', { name: route.label, exact: true }).click();
      await expect(page).toHaveURL(route.url);
      await expect(sidebar).toBeVisible();
    }

    const header = page.getByRole('banner');
    await header.getByRole('link', { name: 'New Purchase' }).click();
    await expect(header.getByRole('link', { name: 'New Purchase' })).toHaveClass(/\bactive\b/);
    await expect(header.getByRole('link', { name: 'New Purchase' })).toHaveAttribute(
      'aria-current',
      'page',
    );
    await expect(page.getByText('Record Purchase')).toBeVisible();

    await header.getByRole('link', { name: 'Vouchers' }).click();
    await expect(header.getByRole('link', { name: 'Vouchers' })).toHaveClass(/\bactive\b/);
    await expect(header.getByRole('link', { name: 'New Purchase' })).not.toHaveClass(/\bactive\b/);
    await expect(page.getByRole('tab', { name: 'Vouchers' })).toHaveAttribute(
      'aria-selected',
      'true',
    );

    await header.getByRole('link', { name: 'POS Terminal' }).click();
    await expect(header.getByRole('link', { name: 'POS Terminal' })).toHaveClass(/\bactive\b/);

    // Verify navigation skeleton shows while fetching an uncached route and hides after swap
    await page.route('**/inventory', async (route) => {
      await new Promise((r) => setTimeout(r, 180));
      await route.continue();
    });
    await page.evaluate(() => (window as unknown as { ERP: { clearClientCache: () => void } }).ERP.clearClientCache());
    await sidebar.getByRole('link', { name: 'Stock & Batches', exact: true }).click();
    await expect(page.locator('#erp-nav-skeleton')).toBeVisible();
    await expect(page).toHaveURL(/\/inventory$/);
    await expect(page.locator('#erp-nav-skeleton')).toBeHidden();
    await page.unroute('**/inventory');
  });

  test('verifies POS dual-unit & stacked discount math, hold/resume, and checkout', async ({
    page,
  }) => {
    await signInAsAdmin(page);
    await page
      .getByRole('navigation', { name: 'Main navigation' })
      .getByRole('link', { name: 'POS Terminal', exact: true })
      .click();
    await expect(page).toHaveURL(/\/pos$/);

    await page.getByRole('button', { name: /Napa Extra 500mg/i }).click();
    await page.getByLabel('Big qty for Napa Extra 500mg').fill('1');
    await page.getByLabel('Small qty for Napa Extra 500mg').fill('20');
    await expect(page.locator('#pos-payable')).toHaveText('৳ 300.00');

    await page.getByLabel('Discount type', { exact: true }).selectOption('percent');
    await page.getByLabel('Discount value (F4)').fill('10');
    await page.getByLabel('Special discount value').fill('20');
    await expect(page.locator('#pos-payable')).toHaveText('৳ 250.00');

    await page.getByRole('button', { name: 'Hold', exact: true }).click();
    await expect(page.getByText('Sale put on hold.')).toBeVisible();
    await page.getByRole('button', { name: /Holds \(/i }).click();
    await page.getByRole('button', { name: 'Resume' }).first().click();
    await expect(page.getByText('Held order restored.')).toBeVisible();

    await page.getByRole('button', { name: 'Pay & Save' }).click();
    await expect(page.getByText(/Sale INV-.* completed\./)).toBeVisible();
  });

  test('verifies module tabs, accounting balance, employee accounts & cashier restriction, and sign out', async ({
    page,
  }) => {
    await signInAsAdmin(page);
    const sidebar = page.getByRole('navigation', { name: 'Main navigation' });

    await sidebar.getByRole('link', { name: 'Stock & Batches', exact: true }).click();
    await expect(page.getByText(/Total MRP Valuation:/)).toBeVisible();
    await page.getByRole('tab', { name: 'Batches & Expiry' }).click();
    await page.getByRole('tab', { name: 'Stock Adjustments' }).click();
    await page.getByRole('tab', { name: 'Item Ledger' }).click();

    await sidebar.getByRole('link', { name: 'Accounting & COA', exact: true }).click();
    await page.getByRole('tab', { name: 'Trial Balance' }).click();
    await expect(page.getByText(/Trial Balance Total/)).toBeVisible();
    await page.getByRole('tab', { name: 'Income Statement' }).click();
    await expect(page.getByText('Net Profit / (Loss)', { exact: true }).first()).toBeVisible();
    await page.getByRole('tab', { name: 'Balance Sheet' }).click();
    await expect(page.getByText(/Liabilities & Owners Equity/)).toBeVisible();

    await sidebar.getByRole('link', { name: 'Employee Accounts', exact: true }).click();
    await expect(
      page.getByRole('heading', { name: 'Employee Accounts & Permissions' }),
    ).toBeVisible();

    const uniqueEmail = `blade.staff.${Date.now()}@pharmacy.local`;
    await page.getByRole('button', { name: /New Employee Account/i }).click();
    await page.getByLabel('Full Name *').fill('Zayed Khan');
    await page.getByLabel('Work Email *').fill(uniqueEmail);
    await page.getByLabel('Password *').fill('StaffPass123!');
    await page.getByLabel('System Role *').selectOption('pharmacist');
    await expect(page.getByLabel('Designation *')).toHaveValue('Staff Pharmacist');
    await page.getByRole('button', { name: 'Create Employee' }).click();
    await expect(page.getByText(uniqueEmail)).toBeVisible();

    await page.getByRole('button', { name: 'Sign out', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Sign In to ERP' })).toBeVisible();

    await page.getByLabel('Work Email').fill('cashier@pharmacy.local');
    await page.getByLabel('Password', { exact: true }).fill('Password123!');
    await page.getByRole('button', { name: 'Sign In to ERP' }).click();

    await expect(sidebar).toBeVisible();
    await expect(sidebar.getByRole('link', { name: 'Dashboard', exact: true })).toBeVisible();
    await expect(sidebar.getByRole('link', { name: 'POS Terminal', exact: true })).toBeVisible();
    await expect(sidebar.getByRole('link', { name: 'Employee Accounts', exact: true })).toHaveCount(0);
    await expect(sidebar.getByRole('link', { name: 'Accounting & COA', exact: true })).toHaveCount(0);

    await page.goto('/accounts');
    await expect(page.getByRole('main').getByText('Access Restricted')).toBeVisible();
    await page.goto('/accounting');
    await expect(page.getByRole('main').getByText('Access Restricted')).toBeVisible();
  });

  test('renders empty state on unmatched search and error state with retry recovery', async ({
    page,
  }) => {
    await signInAsAdmin(page);
    const sidebar = page.getByRole('navigation', { name: 'Main navigation' });

    await sidebar.getByRole('link', { name: 'POS Terminal', exact: true }).click();
    await page.getByLabel('Scan barcode or search product').fill('NONEXISTENT-XYZ-999');
    await expect(page.getByText('No medicines match your filter')).toBeVisible();
    await page.getByRole('button', { name: 'Clear Filters' }).click();
    await expect(page.getByRole('button', { name: /Napa Extra 500mg/i })).toBeVisible();

    let failOnce = true;
    await page.route('**/api/v1/reports/sales-profit', async (route) => {
      if (failOnce) {
        failOnce = false;
        await route.fulfill({ status: 500, json: { success: false, message: 'Server error' } });
      } else {
        await route.continue();
      }
    });

    await sidebar.getByRole('link', { name: 'Business Analytics', exact: true }).click();
    await expect(page.getByRole('alert')).toBeVisible();
    await expect(page.getByText('Failed to load data')).toBeVisible();
    await page.getByRole('button', { name: 'Retry' }).click();
    await expect(page.getByText(/Filtered Net Sales:/)).toBeVisible();
  });

  test('renders cleanly on mobile (375px) with zero horizontal overflow across all modules and working drawer', async ({
    page,
  }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto('/');
    await expect(page.getByRole('button', { name: 'Sign In to ERP' })).toBeVisible();

    const assertNoOverflow = async (label: string) => {
      const dims = await page.evaluate(() => ({
        scrollWidth: document.documentElement.scrollWidth,
        clientWidth: document.documentElement.clientWidth,
      }));
      expect(dims.scrollWidth, `Horizontal overflow on ${label}`).toBeLessThanOrEqual(
        dims.clientWidth,
      );
    };

    await assertNoOverflow('login');

    await page.getByRole('button', { name: 'Fill credentials' }).click();
    await page.getByRole('button', { name: 'Sign In to ERP' }).click();
    await expect(page.getByRole('button', { name: 'Open mobile navigation' })).toBeVisible();
    await expect(page.locator('#erp-desktop-sidebar')).toBeHidden();
    await assertNoOverflow('dashboard');

    // Open mobile drawer, navigate via drawer link, verify drawer auto-closes
    await page.getByRole('button', { name: 'Open mobile navigation' }).click();
    const drawer = page.locator('#erp-mobile-drawer');
    await expect(drawer).toHaveClass(/\bopen\b/);
    await drawer.getByRole('link', { name: 'POS Terminal', exact: true }).click();
    await expect(page).toHaveURL(/\/pos$/);
    await expect(drawer).not.toHaveClass(/\bopen\b/);
    await assertNoOverflow('pos');

    const paths = [
      '/sales',
      '/sales?tab=collections',
      '/purchases',
      '/purchases?tab=create',
      '/products',
      '/inventory',
      '/inventory?tab=adjustments',
      '/parties',
      '/parties?tab=supplier_payment',
      '/accounting',
      '/accounting?tab=vouchers',
      '/reports',
      '/accounts',
      '/settings',
    ];

    for (const p of paths) {
      await page.goto(p);
      await expect(page.locator('#erp-page-content')).toBeVisible();
      await assertNoOverflow(p);
    }

    // Mobile logout + Back button must NOT restore authenticated ERP screens
    await page.getByRole('button', { name: 'Open mobile navigation' }).click();
    await expect(drawer).toHaveClass(/\bopen\b/);
    await page.getByRole('button', { name: 'Sign out mobile' }).click();
    await expect(page.getByRole('button', { name: 'Sign In to ERP' })).toBeVisible();

    await page.goBack();
    await expect(page.getByRole('button', { name: 'Sign In to ERP' })).toBeVisible();
    await expect(page.locator('#erp-page-content')).toHaveCount(0);

    await page.goBack();
    await expect(page.getByRole('button', { name: 'Sign In to ERP' })).toBeVisible();
    await expect(page.locator('#erp-page-content')).toHaveCount(0);
  });

  test('verifies pharmacy manager workflows: VAT receipt, instant purchase, barcode/rack/opening stock, party edit, reports & cashier receipt', async ({
    page,
  }) => {
    await signInAsAdmin(page);
    const sidebar = page.getByRole('navigation', { name: 'Main navigation' });

    // 1. Products: create medicine with Barcode, Rack & Opening Stock
    await sidebar.getByRole('link', { name: 'Medicines & Catalog', exact: true }).click();
    await expect(page).toHaveURL(/\/products$/);
    const code = `QA-${Date.now().toString().slice(-4)}`;
    await page.getByRole('button', { name: '+ Add Medicine' }).click();
    await page.locator('#pm-name').fill('QA Manager Syrup 100ml');
    await page.locator('#pm-code').fill(code);
    await page.locator('#pm-barcode').fill(`890${Date.now().toString().slice(-7)}`);
    await page.locator('#pm-rack').fill('R-QA9');
    await page.locator('#pm-open').fill('5');
    await page.locator('#pm-cost').fill('80');
    await page.locator('#pm-mrp').fill('120');
    await page.getByRole('button', { name: 'Save Medicine' }).click();
    await expect(page.getByText('QA Manager Syrup 100ml')).toBeVisible();
    await expect(page.getByText('Rack R-QA9')).toBeVisible();

    // 2. Parties: edit existing registered customer
    await sidebar.getByRole('link', { name: 'Customers & Suppliers', exact: true }).click();
    await expect(page).toHaveURL(/\/parties$/);
    await page.locator('[data-edit-party]').first().click();
    await page.locator('#pt-mobile').fill('01799001122');
    await page.locator('#party-form button[type="submit"]').click();
    await expect(page.getByText('01799001122').first()).toBeVisible();

    // 3. POS: VAT + Print without discount + Pay & Print receipt + Instant Purchase add to cart
    await sidebar.getByRole('link', { name: 'POS Terminal', exact: true }).click();
    await expect(page).toHaveURL(/\/pos$/);
    await page.getByRole('button', { name: /Napa Extra 500mg/i }).click();
    await page.getByLabel('Discount value (F4)').fill('10');
    await page.locator('#pos-vat').fill('15');
    await expect(page.locator('#pos-payable')).toHaveText('৳ 255.00');
    await page.locator('#pos-no-disc-print').check();
    await page.getByRole('button', { name: 'Pay & Print' }).click();
    await expect(page.locator('#pos-receipt-body')).toContainText('৳ 15.00');
    await expect(page.locator('#pos-receipt-body')).toContainText('৳ 255.00');
    await expect(page.locator('#pos-receipt-body')).not.toContainText('Discount');
    await page.locator('#pos-receipt-modal [data-modal-close="pos-receipt-modal"]').first().click();

    await page.getByRole('button', { name: 'Instant Purchase' }).click();
    await page.locator('#pos-instant-form input[name="big_qty"]').fill('2');
    await page.getByRole('button', { name: 'Save & Add to Cart' }).click();
    await expect(page.locator('#pos-line-count')).toHaveText('1');

    // 4. Purchases: live Due calculation on New Purchase
    await sidebar.getByRole('link', { name: 'Purchases', exact: true }).click();
    await expect(page).toHaveURL(/\/purchases$/);
    await page.getByRole('tab', { name: 'New Purchase' }).click();
    await expect(page.locator('#pur-due')).toBeVisible();

    // 5. Reports: Status filter & Purchase Summary tab
    await sidebar.getByRole('link', { name: 'Business Analytics', exact: true }).click();
    await expect(page).toHaveURL(/\/reports$/);
    await page.locator('#rep-sp-status').selectOption('paid');
    await page.getByRole('button', { name: 'Apply' }).click();
    await expect(page.getByText(/Filtered Net Sales:/)).toBeVisible();
    await page.getByRole('tab', { name: 'Purchase Summary' }).click();
    await expect(page.getByText(/Total Purchases:/)).toBeVisible();

    // 6. Cashier can open View Receipt on Dashboard without 403
    await page.getByRole('button', { name: 'Sign out', exact: true }).click();
    await page.getByLabel('Work Email').fill('cashier@pharmacy.local');
    await page.getByLabel('Password', { exact: true }).fill('Password123!');
    await page.getByRole('button', { name: 'Sign In to ERP' }).click();
    await expect(page.getByText('Recent Transactions')).toBeVisible();
    await page.locator('[data-view-sale]').first().click();
    await expect(page.locator('#dash-receipt-body')).toContainText('Grand Total');
    await expect(page.locator('#dash-receipt-body')).toContainText('Print Receipt');
  });
});
