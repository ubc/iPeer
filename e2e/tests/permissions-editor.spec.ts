import { expect, test, type Page } from '../support/test';
import { expectAccessDenied, flashMessage, login, pageTitle } from '../support/helpers';
import {
  changePermission,
  expectPermissionActions,
  openPermissionsEditor,
  PERMISSION_ACTIONS,
  type PermissionAccess,
} from '../support/permissions';
import { INSTRUCTOR_PERMISSIONS, ROLES, USERS } from '../support/seed';

// Ported from app/tests/cases/system/permissions_editor.test.php.

const EDITOR = INSTRUCTOR_PERMISSIONS.permissionsEditor;
const MIXEVALS = INSTRUCTOR_PERMISSIONS.mixedEvaluations;

test.beforeEach(async ({ page }) => {
  await login(page, USERS.superAdmin);
});

async function allowEditorForInstructors(page: Page): Promise<void> {
  await changePermission(page, ROLES.instructor, EDITOR.name, 'Allow All');
}

test('the editor opens on the superadmin role, and the role list switches the role', async ({
  page,
}) => {
  await page.goto('/accesses/view');
  await expect(pageTitle(page)).toContainText('Permissions Editor > superadmin');

  await page.getByLabel('Role:').selectOption(ROLES.instructor);
  await expect(pageTitle(page)).toContainText('Permissions Editor > instructor');
});

test('allowing every action of a permission lets that role reach the page', async ({ page }) => {
  await allowEditorForInstructors(page);

  await login(page, USERS.instructor1);
  await openPermissionsEditor(page, ROLES.student);
  await expect(pageTitle(page)).toContainText('Permissions Editor > student');
});

test('denying every action of a permission stops that role from reaching the page', async ({
  page,
}) => {
  await allowEditorForInstructors(page);
  await changePermission(page, ROLES.instructor, EDITOR.name, 'Deny All');

  await login(page, USERS.instructor1);
  await page.goto(`/accesses/view/${ROLES.student}`);
  await expectAccessDenied(page);
});

test('denying one action changes only that action, and the role keeps the page', async ({
  page,
}) => {
  expect(await changePermission(page, ROLES.instructor, MIXEVALS.name, 'Deny Create')).toEqual({
    ...MIXEVALS.seeded,
    Create: 'Deny',
  });
  // Only Create flipped, so only Create is now offered the other way round.
  await expectPermissionActions(page, ROLES.instructor, MIXEVALS.name, [
    'Allow Create',
    'Deny Read',
    'Deny Update',
    'Deny Delete',
  ]);

  // A page stays reachable while any one of its actions is still allowed, so
  // the role keeps the page it was only partly denied.
  await login(page, USERS.instructor1);
  await page.goto('/mixevals');
  await expect(pageTitle(page)).toContainText('Mixed Evaluations');
});

test('denied actions can be allowed again one at a time, and the role gets the page back', async ({
  page,
}) => {
  // Each change must flip only its own action.
  let expected: PermissionAccess = MIXEVALS.seeded;
  for (const action of PERMISSION_ACTIONS) {
    expected = { ...expected, [action]: 'Deny' };
    expect(
      await changePermission(page, ROLES.instructor, MIXEVALS.name, `Deny ${action}`),
      `after Deny ${action}`
    ).toEqual(expected);
  }

  await login(page, USERS.instructor1);
  await page.goto('/mixevals');
  await expectAccessDenied(page);

  await login(page, USERS.superAdmin);
  for (const action of PERMISSION_ACTIONS) {
    expected = { ...expected, [action]: 'Allow' };
    expect(
      await changePermission(page, ROLES.instructor, MIXEVALS.name, `Allow ${action}`),
      `after Allow ${action}`
    ).toEqual(expected);
  }

  await login(page, USERS.instructor1);
  await page.goto('/mixevals');
  await expect(pageTitle(page)).toContainText('Mixed Evaluations');
});

test('a link to a permission change changes nothing', async ({ page, testDatabase, baseURL }) => {
  const access = async () =>
    (await testDatabase.connection.query('SELECT * FROM aros_acos ORDER BY id'))[0];
  const before = await access();

  // Permission 11 of the admin role, as a link on a page of the app.
  await page.goto('/accesses/edit/allow/11/2', { referer: new URL('/home', baseURL).href });
  await expect(flashMessage(page)).toHaveText('Error: Updating Permissions failed.');
  await expect(page).toHaveURL(/\/accesses\/view\/2$/);
  expect(await access()).toEqual(before);
});
