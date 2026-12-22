import { expect, test, type Dialog, type Locator, type Page } from '@playwright/test';
import path from 'path';
import { PASSWORD } from './seed';
import { ACCESS, LOGIN } from './messages';

// Signs the user in and returns the URL of the page that the login leads to.
// It does not open that page: the test opens the page it needs next.
export async function login(page: Page, username: string, password = PASSWORD): Promise<string> {
  return test.step(
    `Log in as ${username}`,
    async () => {
      // Posts the login form without loading it, which is faster than filling
      // it in. login.spec.ts tests the form itself, and logging out.
      // Without the cookies, the post starts a new session, so any earlier
      // user is no longer signed in. The session is bound to the user agent,
      // and page.request sends the same one as the page.
      await page.context().clearCookies();
      const response = await page.request.post('/login', {
        form: {
          'data[Guard][username]': username,
          'data[Guard][password]': password,
          auth_method: 'default',
        },
        maxRedirects: 0,
      });
      // A successful login redirects away from the login page.
      expect(response.status(), `login of ${username}: status`).toBe(302);
      // The login page itself, also with a notice such as ?notice=inactive,
      // means the server signed the user out again.
      const landing = response.headers()['location'] ?? '';
      expect(landing, `login of ${username}: redirect`).toBeTruthy();
      const path = new URL(landing, response.url()).pathname;
      expect(path, `login of ${username}: not the login page`).not.toBe('/login');
      return landing;
    },
    { box: true }
  );
}

// Posts the login form like login() and checks that the login is refused:
// the login page is shown again, with its error message.
export async function expectLoginRefused(
  page: Page,
  username: string,
  password: string
): Promise<void> {
  await test.step(
    `Login of ${username} is refused`,
    async () => {
      await page.context().clearCookies();
      const response = await page.request.post('/login', {
        form: {
          'data[Guard][username]': username,
          'data[Guard][password]': password,
          auth_method: 'default',
        },
        maxRedirects: 0,
      });
      expect(response.status(), `login of ${username}: status`).toBe(200);
      expect(await response.text(), `login of ${username}: message`).toContain(LOGIN.refused);
    },
    { box: true }
  );
}

export function nav(page: Page): Locator {
  return page.locator('#navigationOuter');
}

export async function expectTabs(page: Page, tabs: string[]): Promise<void> {
  await test.step(
    `Expect tabs ${tabs.join(', ')}`,
    async () => {
      // iPeer builds the tab bar from the permissions of the account, so the tabs
      // that are absent matter as much as the tabs that are present.
      const all = ['Home', 'Courses', 'Users', 'Evaluation', 'Admin'];
      for (const tab of all) {
        const link = nav(page).getByRole('link', { name: tab, exact: true });
        await expect(link, `tab ${tab}`).toHaveCount(tabs.includes(tab) ? 1 : 0);
      }
    },
    { box: true }
  );
}

export function goodMessage(page: Page): Locator {
  return page.locator('div.good-message');
}

export function flashMessage(page: Page): Locator {
  // Only the default flash element renders this id. A message set with the
  // 'good' key renders through elements/good.ctp instead, so use goodMessage().
  return page.locator('#flashMessage');
}

export function errorMessage(page: Page): Locator {
  return page.locator('.error-message');
}

export async function expectAccessDenied(page: Page): Promise<void> {
  await test.step(
    'Expect access denied',
    async () => {
      // A refused page sends the visitor to the home page with a message that
      // names no permission, so the message and the landing page are all there
      // is to tell a refusal from a working page.
      await expect(flashMessage(page)).toContainText(ACCESS.deniedStart);
      await expect(page).toHaveURL(/\/home$/);
    },
    { box: true }
  );
}

// Runs `act`, which must make the page ask `question` with confirm(). Only that
// question is accepted: any other dialog is dismissed, so an unexpected
// confirmation cannot let a destructive action through. Fails when the
// question does not come.
export async function withConfirmation(
  page: Page,
  question: string,
  act: () => Promise<void>
): Promise<void> {
  const asked: string[] = [];
  const handler = (dialog: Dialog) => {
    asked.push(dialog.message());
    void (dialog.message() === question ? dialog.accept() : dialog.dismiss());
  };
  page.on('dialog', handler);
  try {
    await act();
  } finally {
    page.off('dialog', handler);
  }
  expect(asked, 'confirmation questions').toEqual([question]);
}

export function pageTitle(page: Page): Locator {
  // Holds the breadcrumb as well as the title.
  return page.locator('h1.title');
}

// The h3 headings of a section of a page, such as 'Peer Evaluations' on the
// home page. The view wraps each such section in a <section> named by its
// h2, which gives it the region role.
export function sectionHeadings(page: Page, section: string): Locator {
  return page
    .getByRole('region', { name: section, exact: true })
    .getByRole('heading', { level: 3 });
}

// A table by its accessible name: the text of the heading that its
// aria-labelledby points at. When two tables of a page share a heading text,
// as on the home page, find the table inside its named section instead.
export function labelledTable(page: Page, name: string): Locator {
  return page.getByRole('table', { name, exact: true });
}

export function idFromUrl(page: Page): string {
  const parts = new URL(page.url()).pathname.split('/');
  return parts[parts.length - 1];
}

// The path of a file in e2e/fixtures, for an upload.
export function fixture(name: string): string {
  return path.join(__dirname, '..', 'fixtures', name);
}

// An upload with an extension the import pages do not allow.
export function notCsvFile(name: string): { name: string; mimeType: string; buffer: Buffer } {
  return {
    name: `${name}.docx`,
    mimeType: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    buffer: Buffer.from('not a CSV file'),
  };
}
