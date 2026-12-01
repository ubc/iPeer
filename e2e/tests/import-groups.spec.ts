import { expect, test, type Page, type Route } from '../support/test';
import { expectGroupMembers, openGroupList } from '../support/groups';
import {
  fixture,
  flashMessage,
  idFromUrl,
  labelledTable,
  login,
  notCsvFile,
  pageTitle,
} from '../support/helpers';
import { COURSES, STUDENTS, USERS } from '../support/seed';
import { GROUP_IMPORT, UPLOAD } from '../support/messages';

// Ported from app/tests/cases/system/import_groups.test.php.
// The CSV files are the ones the old tests used.

// Who each CSV in e2e/fixtures names.
const BY_USERNAME = [STUDENTS.matt, STUDENTS.johnny, STUDENTS.travis];
const BY_NUMBER = [STUDENTS.ed, STUDENTS.alex, STUDENTS.matt, STUDENTS.damien];

type CsvFile = string | { name: string; mimeType: string; buffer: Buffer };

// Opens the import page and fills in the form, but does not send it.
async function fillCsvImport(
  page: Page,
  courseId: string,
  file: CsvFile,
  identifier: 'Username' | 'Student No.' = 'Username'
): Promise<void> {
  await page.goto(`/groups/import/${courseId}`);
  await page.locator('input[type="file"]').setInputFiles(file);
  await page.getByLabel(identifier, { exact: true }).check();
}

async function importCsv(
  page: Page,
  courseId: string,
  file: CsvFile,
  identifier: 'Username' | 'Student No.' = 'Username'
): Promise<void> {
  await fillCsvImport(page, courseId, file, identifier);
  await page.getByRole('button', { name: 'Import' }).click();
}

// Counts the import requests that the page sends from now on.
// The path is /groups/import/<course id>, or /groups/import when the course
// is chosen from the list.
function countImportPosts(page: Page, path: string): () => number {
  let count = 0;
  page.on('request', (request) => {
    if (request.method() === 'POST' && new URL(request.url()).pathname === path) {
      count++;
    }
  });
  return () => count;
}

const PROCESSED = 'The group CSV file was processed.';

async function openGroup(page: Page, courseId: string, name: string): Promise<string> {
  await openGroupList(page, courseId);
  await page.getByRole('link', { name: new RegExp(`^${name} \\(`) }).click();
  await expect(pageTitle(page)).toContainText('Groups > View');
  await expect(page).toHaveURL(/\/groups\/view\/\d+$/);
  return idFromUrl(page);
}

test('an import with no file is refused', async ({ page }) => {
  await login(page, USERS.instructor2);

  await page.goto(`/groups/import/${COURSES.apsc201.id}`);
  await page.getByRole('button', { name: 'Import' }).click();
  await expect(flashMessage(page)).toHaveText(UPLOAD.noFile);

  await openGroupList(page, COURSES.apsc201.id);
  await expect(page.getByRole('link', { name: /^Team \(/ })).toHaveCount(0);
});

test('an import of a file type that is not allowed is refused', async ({ page }) => {
  await login(page, USERS.instructor2);

  await importCsv(page, COURSES.apsc201.id, notCsvFile('groups'));
  await expect(flashMessage(page)).toHaveText(UPLOAD.wrongExtension);

  await openGroupList(page, COURSES.apsc201.id);
  await expect(page.getByRole('link', { name: /^Team \(/ })).toHaveCount(0);
});

test('a valid CSV creates the listed groups with the listed members', async ({ page }) => {
  await login(page, USERS.instructor2);

  await importCsv(page, COURSES.apsc201.id, fixture('importGroup.csv'));
  await expect(page.locator('#title')).toHaveText(PROCESSED);

  const groups = labelledTable(page, 'Groups Created');
  await expect(groups.getByRole('cell', { name: 'Team', exact: true })).toBeVisible();
  const placed = labelledTable(page, 'Students Placed');
  for (const student of BY_USERNAME) {
    await expect(placed.getByRole('cell', { name: student.username, exact: true })).toBeVisible();
  }
  await expect(page.getByRole('heading', { name: 'Students Not Placed' })).toHaveCount(0);

  const groupId = await openGroup(page, COURSES.apsc201.id, 'Team');
  await expect(page.getByRole('cell', { name: 'Team', exact: true })).toBeVisible();
  await page.goto(`/groups/edit/${groupId}`);
  await expect(page.locator('#GroupGroupName')).toHaveValue('Team');
  await expectGroupMembers(
    page,
    BY_USERNAME.map((s) => s.number)
  );
});

test('an import reports the students it could not place', async ({ page }) => {
  await login(page, USERS.instructor1);

  // The CSV names accounts that do not exist, students of other courses and
  // accounts that are not students of this course.
  await importCsv(page, COURSES.mech328.id, fixture('invalidGroupMembers.csv'));
  await expect(page.locator('#title')).toHaveText(PROCESSED);

  await expect(page.getByRole('heading', { name: 'Students Placed' })).toHaveCount(0);
  const notPlaced = labelledTable(page, 'Students Not Placed');
  for (const username of [
    USERS.instructor1,
    STUDENTS.chris.username,
    STUDENTS.johnny.username,
    USERS.superAdmin,
    'tutor3',
    // These two accounts do not exist at all.
    'redshirt9998',
    'redshirt9999',
  ]) {
    await expect(notPlaced.getByRole('cell', { name: username, exact: true })).toBeVisible();
  }

  // The group is created, but with none of those students in it.
  const groupId = await openGroup(page, COURSES.mech328.id, 'Team Supreme');
  await expect(page.getByRole('cell', { name: 'Team Supreme', exact: true })).toBeVisible();
  await page.goto(`/groups/edit/${groupId}`);
  await expect(page.locator('#selected_groups option')).toHaveCount(0);
});

test('an import can match students by student number', async ({ page }) => {
  await login(page, USERS.instructor1);

  await importCsv(page, COURSES.mech328.id, fixture('groupsStudentNo.csv'), 'Student No.');
  await expect(page.locator('#title')).toHaveText(PROCESSED);

  const placed = labelledTable(page, 'Students Placed');
  for (const student of BY_NUMBER) {
    await expect(placed.getByRole('cell', { name: student.number, exact: true })).toBeVisible();
  }
  await expect(page.getByRole('heading', { name: 'Students Not Placed' })).toHaveCount(0);

  const groupId = await openGroup(page, COURSES.mech328.id, 'Best Team');
  await page.goto(`/groups/edit/${groupId}`);
  await expectGroupMembers(
    page,
    BY_NUMBER.map((s) => s.number)
  );
});

// A second import that overlaps the first one can create every group twice,
// so the page sends the form only once.

test('a second click on Import while the import runs sends nothing', async ({ page }) => {
  const courseId = COURSES.apsc201.id;
  await login(page, USERS.instructor2);
  await fillCsvImport(page, courseId, fixture('importGroup.csv'));

  // Hold the first import request until after the second click, so the page
  // stays open as it does while a slow import runs. Later requests go through.
  let posts = 0;
  let releaseFirst: (() => Promise<void>) | undefined;
  const firstSent = new Promise<void>((resolve) => {
    void page.route(`**/groups/import/${courseId}`, async (route: Route) => {
      if (route.request().method() !== 'POST') {
        await route.continue();
        return;
      }
      posts++;
      if (posts > 1) {
        await route.continue();
        return;
      }
      // The browser cancels this request if the page sends the form again.
      releaseFirst = () => route.continue().catch(() => undefined);
      resolve();
    });
  });

  // While a navigation is open, Playwright cannot act on the page, so the
  // page itself tries again: a click (the guard disables the button) and a
  // submit from script (the guard refuses a second submit).
  let secondClickDone!: () => void;
  const secondClicked = new Promise<void>((resolve) => (secondClickDone = resolve));
  await page.exposeFunction('secondClickDone', () => secondClickDone());
  await page.evaluate(() => {
    const button = document.querySelector<HTMLInputElement>(
      '#groupsimport form input[type="submit"]'
    );
    button?.addEventListener(
      'click',
      () => {
        setTimeout(() => {
          button.click();
          button.form?.requestSubmit();
          (window as unknown as { secondClickDone: () => void }).secondClickDone();
        }, 500);
      },
      { once: true }
    );
  });

  // click() waits for the navigation it starts, which waits for the held
  // request, so it is awaited only after the release.
  const clicked = page.getByRole('button', { name: 'Import' }).click();
  await firstSent;
  await secondClicked;
  await releaseFirst?.();
  await clicked;

  await expect(page.locator('#title')).toHaveText(PROCESSED);
  expect(posts).toBe(1);

  await openGroupList(page, courseId);
  await expect(page.getByRole('link', { name: /^Team \(/ })).toHaveCount(1);
});

test('a second tab cannot import into the same course for a few seconds', async ({ page }) => {
  const courseId = COURSES.apsc201.id;
  // Stop the page clocks, so the time between the two imports is always
  // within the refuse time, however slow the run is.
  await page.context().clock.setFixedTime(new Date());
  await login(page, USERS.instructor2);
  await importCsv(page, courseId, fixture('importGroup.csv'));
  await expect(page.locator('#title')).toHaveText(PROCESSED);

  // The tabs of one browser share localStorage.
  const second = await page.context().newPage();
  const posts = countImportPosts(second, `/groups/import/${courseId}`);
  await importCsv(second, courseId, fixture('importGroup.csv'));
  await expect(second.getByRole('status')).toHaveText(GROUP_IMPORT.sentRecently);
  await expect(second).toHaveURL(new RegExp(`/groups/import/${courseId}$`));
  expect(posts()).toBe(0);
});

test('without localStorage, a second tab can still import', async ({ page }) => {
  const courseId = COURSES.apsc201.id;
  // A browser can refuse localStorage, for example when site data is blocked.
  await page.context().addInitScript(() => {
    Object.defineProperty(window, 'localStorage', {
      get() {
        throw new DOMException('Storage is not allowed.', 'SecurityError');
      },
    });
  });
  await login(page, USERS.instructor2);
  await importCsv(page, courseId, fixture('importGroup.csv'));
  await expect(page.locator('#title')).toHaveText(PROCESSED);

  const second = await page.context().newPage();
  const posts = countImportPosts(second, `/groups/import/${courseId}`);
  await importCsv(second, courseId, fixture('importGroup.csv'));
  await expect(second.locator('#title')).toHaveText(PROCESSED);
  expect(posts()).toBe(1);
});

test('a second tab cannot import into a course chosen from the list', async ({ page }) => {
  const courseId = COURSES.apsc201.id;
  await page.context().clock.setFixedTime(new Date());
  await login(page, USERS.instructor2);

  // Without a course id in the URL, the course is a field of the form.
  const importInto = async (tab: Page) => {
    await tab.goto('/groups/import');
    await tab.locator('input[type="file"]').setInputFiles(fixture('importGroup.csv'));
    await tab.getByLabel('Username', { exact: true }).check();
    await tab.getByLabel('Into iPeer Course').selectOption(courseId);
    await tab.getByRole('button', { name: 'Import' }).click();
  };
  await importInto(page);
  await expect(page.locator('#title')).toHaveText(PROCESSED);

  const second = await page.context().newPage();
  const posts = countImportPosts(second, '/groups/import');
  await importInto(second);
  await expect(second.getByRole('status')).toHaveText(GROUP_IMPORT.sentRecently);
  expect(posts()).toBe(0);
});

test('a refused upload does not block a corrected retry', async ({ page }) => {
  const courseId = COURSES.apsc201.id;
  await page.context().clock.setFixedTime(new Date());
  await login(page, USERS.instructor2);

  await importCsv(page, courseId, notCsvFile('groups'));
  await expect(flashMessage(page)).toHaveText(UPLOAD.wrongExtension);

  await importCsv(page, courseId, fixture('importGroup.csv'));
  await expect(page.locator('#title')).toHaveText(PROCESSED);
});
