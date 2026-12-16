import type { RowDataPacket } from 'mysql2/promise';
import { expect, test, type Page } from '../support/test';
import {
  errorMessage,
  flashMessage,
  goodMessage,
  idFromUrl,
  login,
  pageTitle,
} from '../support/helpers';
import type { TestDatabase } from '../support/db';
import { appTime, insertRow } from '../support/insert';
import { COURSES, STUDENTS, USERS } from '../support/seed';
import { COURSE } from '../support/messages';

// Ported from app/tests/cases/system/add_course.test.php.

async function openCourse(page: Page, name: string, title: string): Promise<string> {
  await page.goto('/courses');
  const row = page.getByRole('row').filter({ has: page.getByRole('cell', { name, exact: true }) });
  await row.getByRole('link', { name: title, exact: true }).click();
  // Read the id only once the course page has loaded, not from the list.
  await expect(page).toHaveURL(/\/courses\/home\/\d+$/);
  const courseId = idFromUrl(page);
  await expect(pageTitle(page)).toContainText(name);
  return courseId;
}

test('an admin adds a course with instructors and tutors', async ({ page }) => {
  await login(page, USERS.superAdmin);
  await page.goto('/courses/add');
  await expect(pageTitle(page)).toHaveText('Add Course');

  await page.locator('#CourseCourse').fill('EECE 474 101');
  await page.locator('#CourseTitle').fill('Project Course');

  await page.locator('#CourseInstructors').selectOption({ label: 'Instructor 1' });
  await page.getByRole('link', { name: 'Add Instructor' }).click();
  await page.locator('#CourseInstructors').selectOption({ label: 'Instructor 3' });
  await page.getByRole('link', { name: 'Add Instructor' }).click();

  await page.locator('#CourseTutors').selectOption({ label: 'Tutor 1' });
  await page.getByRole('link', { name: 'Add Tutor' }).click();
  await page.locator('#CourseTutors').selectOption({ label: 'Tutor 3' });
  await page.getByRole('link', { name: 'Add Tutor' }).click();

  await page.locator('#DepartmentDepartment').selectOption(['2', '3']);
  await page.locator('#CourseHomepage').fill('http://www.ece.ubc.ca/course/eece-474');

  await page.getByRole('button', { name: 'Save' }).click();
  await expect(goodMessage(page)).toHaveText(COURSE.created);

  await openCourse(page, 'EECE 474 101', 'Project Course');
  await expect(page.getByRole('link', { name: 'Instructor 1' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Instructor 3' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Tutor 1' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Tutor 3' })).toBeVisible();
});

test('the Add Course form refuses an empty name, a duplicate name and an empty person', async ({
  page,
}) => {
  await login(page, USERS.superAdmin);
  await page.goto('/courses/add');

  await page.getByRole('button', { name: 'Save' }).click();
  await expect(flashMessage(page)).toHaveText(COURSE.createFailed);
  await expect(errorMessage(page)).toHaveText('The course name is required.');

  // Add Instructor and Add Tutor with nothing selected must add no row. The
  // person that is chosen next must become the first row, which is only true
  // if the click with nothing selected was ignored.
  await page.getByRole('link', { name: 'Add Instructor' }).click();
  await page.locator('#CourseInstructors').selectOption({ label: 'Instructor 1' });
  await page.getByRole('link', { name: 'Add Instructor' }).click();
  await expect(page.locator('#Instructor0FullName')).toHaveValue('Instructor 1');
  await expect(page.locator('#instructors div[id^="instructorsList"]')).toHaveCount(1);

  await page.getByRole('link', { name: 'Add Tutor' }).click();
  await page.locator('#CourseTutors').selectOption({ label: 'Tutor 1' });
  await page.getByRole('link', { name: 'Add Tutor' }).click();
  await expect(page.locator('#Tutor0FullName')).toHaveValue('Tutor 1');
  await expect(page.locator('#tutors div[id^="tutorsList"]')).toHaveCount(1);

  // APSC 201 is a seeded course.
  await page.locator('#CourseCourse').fill('APSC 201');
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(errorMessage(page)).toHaveText('A course with this name already exists');

  // The form can fill in a Canvas title that is longer than the field allows.
  await page.locator('#CourseCourse').fill('NEW 100');
  await page.locator('#CourseTitle').evaluate((field: HTMLInputElement) => {
    field.value = 'x'.repeat(81);
  });
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(errorMessage(page)).toHaveText('The title can be at most 80 characters.');
  await expect(page.locator('#CourseTitle')).toHaveValue('x'.repeat(81));
});

test('an instructor who creates a course becomes its instructor by default', async ({ page }) => {
  await login(page, USERS.instructor1);

  await page.goto('/courses/add');
  await page.locator('#CourseCourse').fill('CPSC 101 101');
  await page.locator('#CourseTitle').fill('Introductory Course to Programming');
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(goodMessage(page)).toHaveText(COURSE.created);

  const courseId = await openCourse(page, 'CPSC 101 101', 'Introductory Course to Programming');
  await page.goto(`/courses/edit/${courseId}`);

  await expect(page.locator('#Instructor0FullName')).toHaveValue('Instructor 1');
  await expect(page.locator('#Tutor0FullName')).toHaveCount(0);

  // instructor1 is in the Applied Science faculty, so its departments are
  // selected for them.
  await expect(page.locator('#DepartmentDepartment')).toHaveValues(['1', '2']);
});

test('an inactive course gets limited access and is listed apart', async ({ page }) => {
  await login(page, USERS.superAdmin);

  await page.goto('/courses/add');
  await page.locator('#CourseCourse').fill('EECE 450 101');
  await page.locator('#CourseTitle').fill('Course To Deactivate');
  await page.locator('#CourseInstructors').selectOption({ label: 'Instructor 1' });
  await page.getByRole('link', { name: 'Add Instructor' }).click();
  await page.locator('#CourseTutors').selectOption({ label: 'Tutor 1' });
  await page.getByRole('link', { name: 'Add Tutor' }).click();
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(goodMessage(page)).toHaveText(COURSE.created);

  const courseId = await openCourse(page, 'EECE 450 101', 'Course To Deactivate');
  await page.goto(`/courses/edit/${courseId}`);

  // Removing a person puts them back in the list that can be chosen from.
  await expect(page.locator('#CourseInstructors option', { hasText: 'Instructor 1' })).toHaveCount(
    0
  );
  await page.locator('#instructorsList0').getByRole('link', { name: 'X' }).click();
  await expect(page.locator('#CourseInstructors option', { hasText: 'Instructor 1' })).toHaveCount(
    1
  );

  await expect(page.locator('#CourseTutors option', { hasText: 'Tutor 1' })).toHaveCount(0);
  await page.locator('#tutorsList0').getByRole('link', { name: 'X' }).click();
  await expect(page.locator('#CourseTutors option', { hasText: 'Tutor 1' })).toHaveCount(1);

  // The status is set by hand: iPeer keeps a course active until someone
  // changes the status, also when the course has no instructor left.
  await page.locator('#status').selectOption('I');
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(goodMessage(page)).toHaveText(COURSE.updated);

  // The course home page says the course is inactive and drops the links that
  // change the course.
  await page.goto(`/courses/home/${courseId}`);
  await expect(page.locator('#CourseHome')).toContainText('Inactive Course (Limited Access)');
  await expect(page.getByRole('link', { name: 'Add Student' })).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'Import Students from CSV' })).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'Import Groups from CSV' })).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'Add Event' })).toHaveCount(0);
  // The read-only links stay.
  await expect(page.getByRole('link', { name: 'List Students' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'List Groups' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'List Evaluation Events' })).toBeVisible();

  await page.goto('/home');
  const inactive = page.getByRole('region', { name: 'Inactive Courses', exact: true });
  await expect(
    inactive.getByRole('heading', { name: 'EECE 450 101 - Course To Deactivate', exact: true })
  ).toHaveCount(1);
});

test('an admin can delete a course', async ({ page }) => {
  await login(page, USERS.superAdmin);

  await page.goto('/courses/add');
  await page.locator('#CourseCourse').fill('EECE 480 101');
  await page.locator('#CourseTitle').fill('Course To Delete');
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(goodMessage(page)).toHaveText(COURSE.created);

  const courseId = await openCourse(page, 'EECE 480 101', 'Course To Delete');

  await page.goto(`/courses/delete/${courseId}`);
  await expect(page.locator('#CourseDeleteForm')).toContainText('EECE 480 101 - Course To Delete');
  await page.getByRole('button', { name: 'Delete Course' }).click();
  await expect(goodMessage(page)).toHaveText(COURSE.deleted);

  await page.goto('/courses');
  await expect(page.getByRole('cell', { name: 'EECE 480 101', exact: true })).toHaveCount(0);
});

// The ids of the rows that belong to a course, read before the delete: after
// it, the course and its events and groups are gone, so the ids are the only
// way to find what is left.
async function courseRowIds({ connection }: TestDatabase, courseId: string) {
  // The ids of the rows of a table whose column has one of the values. IN ()
  // is not valid SQL, so an empty list becomes a list with no real id.
  const ids = async (
    table: string,
    column: string,
    values: readonly number[]
  ): Promise<number[]> => {
    const [rows] = await connection.query<RowDataPacket[]>('SELECT id FROM ?? WHERE ?? IN (?)', [
      table,
      column,
      values.length > 0 ? values : [0],
    ]);
    return rows.map((row) => Number(row.id));
  };
  const events = await ids('events', 'course_id', [Number(courseId)]);
  const groups = await ids('groups', 'course_id', [Number(courseId)]);
  const groupEvents = await ids('group_events', 'event_id', events);
  const rubrics = await ids('evaluation_rubrics', 'event_id', events);
  const mixevals = await ids('evaluation_mixevals', 'event_id', events);
  const surveyGroupSets = await ids('survey_group_sets', 'survey_id', events);
  return { events, groups, groupEvents, rubrics, mixevals, surveyGroupSets };
}

// The rows of each table that belong to the course, by the ids read before.
async function courseRowCounts(
  { connection }: TestDatabase,
  courseId: string,
  ids: Awaited<ReturnType<typeof courseRowIds>>
): Promise<Record<string, number>> {
  // IN () is not valid SQL, so an empty list becomes a list with no real id.
  const list = (values: number[]) => (values.length > 0 ? values : [0]);
  const checks: Record<string, [string, unknown[]]> = {
    courses: ['SELECT COUNT(*) AS n FROM courses WHERE id = ?', [courseId]],
    events: ['SELECT COUNT(*) AS n FROM events WHERE id IN (?)', [list(ids.events)]],
    groups: ['SELECT COUNT(*) AS n FROM `groups` WHERE id IN (?)', [list(ids.groups)]],
    groups_members: [
      'SELECT COUNT(*) AS n FROM groups_members WHERE group_id IN (?)',
      [list(ids.groups)],
    ],
    group_events: [
      'SELECT COUNT(*) AS n FROM group_events WHERE id IN (?)',
      [list(ids.groupEvents)],
    ],
    evaluation_submissions: [
      'SELECT COUNT(*) AS n FROM evaluation_submissions WHERE event_id IN (?)',
      [list(ids.events)],
    ],
    evaluation_simples: [
      'SELECT COUNT(*) AS n FROM evaluation_simples WHERE event_id IN (?)',
      [list(ids.events)],
    ],
    evaluation_rubrics: [
      'SELECT COUNT(*) AS n FROM evaluation_rubrics WHERE id IN (?)',
      [list(ids.rubrics)],
    ],
    evaluation_rubric_details: [
      'SELECT COUNT(*) AS n FROM evaluation_rubric_details WHERE evaluation_rubric_id IN (?)',
      [list(ids.rubrics)],
    ],
    evaluation_mixevals: [
      'SELECT COUNT(*) AS n FROM evaluation_mixevals WHERE id IN (?)',
      [list(ids.mixevals)],
    ],
    evaluation_mixeval_details: [
      'SELECT COUNT(*) AS n FROM evaluation_mixeval_details WHERE evaluation_mixeval_id IN (?)',
      [list(ids.mixevals)],
    ],
    survey_group_sets: [
      'SELECT COUNT(*) AS n FROM survey_group_sets WHERE id IN (?)',
      [list(ids.surveyGroupSets)],
    ],
    survey_groups: [
      'SELECT COUNT(*) AS n FROM survey_groups WHERE group_set_id IN (?)',
      [list(ids.surveyGroupSets)],
    ],
    survey_group_members: [
      'SELECT COUNT(*) AS n FROM survey_group_members WHERE group_set_id IN (?)',
      [list(ids.surveyGroupSets)],
    ],
    email_schedules: [
      'SELECT COUNT(*) AS n FROM email_schedules WHERE course_id = ? OR event_id IN (?)',
      [courseId, list(ids.events)],
    ],
    user_enrols: ['SELECT COUNT(*) AS n FROM user_enrols WHERE course_id = ?', [courseId]],
    user_courses: ['SELECT COUNT(*) AS n FROM user_courses WHERE course_id = ?', [courseId]],
    user_tutors: ['SELECT COUNT(*) AS n FROM user_tutors WHERE course_id = ?', [courseId]],
  };
  const counts: Record<string, number> = {};
  for (const [table, [sql, values]] of Object.entries(checks)) {
    const [[row]] = await connection.query<RowDataPacket[]>(sql, values);
    counts[table] = Number(row.n);
  }
  return counts;
}

test('deleting a course with evaluations leaves none of its rows', async ({
  page,
  testDatabase,
}) => {
  const course = COURSES.mech328;
  // A scheduled email of the course, and one of its events with no course
  // id, so that only the Event clean-up can remove it. No model association
  // links these to the course: the delete callbacks of Course and Event
  // remove them.
  const [eventId] = (await courseRowIds(testDatabase, course.id)).events;
  for (const [emailCourseId, emailEventId] of [
    [course.id, null],
    [null, eventId],
  ]) {
    await insertRow(testDatabase, 'email_schedules', {
      subject: 'Reminder',
      content: 'Hello',
      date: appTime(24 * 60 * 60 * 1000),
      from: '1',
      to: STUDENTS.ed.id,
      sent: 0,
      creator_id: 1,
      created: appTime(),
      course_id: emailCourseId,
      event_id: emailEventId,
    });
  }
  const ids = await courseRowIds(testDatabase, course.id);
  const before = await courseRowCounts(testDatabase, course.id, ids);
  // The seed gives the course rows in every table, so the test covers them all.
  for (const [table, count] of Object.entries(before)) {
    expect(count, `seed rows in ${table}`).toBeGreaterThan(0);
  }

  await login(page, USERS.superAdmin);
  await page.goto(`/courses/delete/${course.id}`);
  await expect(page.locator('#CourseDeleteForm')).toContainText(`${course.name} - ${course.title}`);
  await page.getByRole('button', { name: 'Delete Course' }).click();
  await expect(goodMessage(page)).toHaveText(COURSE.deleted);

  const after = await courseRowCounts(testDatabase, course.id, ids);
  expect(after).toEqual(Object.fromEntries(Object.keys(before).map((table) => [table, 0])));
  // The accounts of the students stay.
  const [[student]] = await testDatabase.connection.query<RowDataPacket[]>(
    'SELECT COUNT(*) AS n FROM users WHERE id = ?',
    [STUDENTS.ed.id]
  );
  expect(Number(student.n)).toBe(1);
});

test('the edit form treats a stored Canvas id as text', async ({ page, testDatabase }) => {
  await testDatabase.connection.query('UPDATE courses SET canvas_id = ? WHERE id = 1', [
    "'-(window.x=1)-'",
  ]);
  await login(page, USERS.superAdmin);
  await page.goto('/courses/edit/1');
  await expect(page.locator('#CourseCourse')).toHaveValue('MECH 328');
  expect(await page.evaluate(() => 'x' in window)).toBe(false);
  // The rest of the page script ran: it removes those who already teach.
  await expect(page.locator('#CourseInstructors option', { hasText: 'Instructor 1' })).toHaveCount(
    0
  );
});
