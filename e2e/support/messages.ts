// The flash messages of the app that the specs check, in one place, so a
// change of wording needs one edit here. A check compares the whole message,
// so it also catches a wrong message. Grouped by the page that shows them.
// Messages that name the test data, such as the row of a failed import,
// stay next to that data in the spec.

// Access and missing records, on many pages.
export const ACCESS = {
  noCourse: 'Error: Course does not exist or you do not have permission to view this course.',
  invalidId: 'Error: Invalid ID.',
  noEvent: "Error: That event does not exist or you don't have access to it",
  // The message ends with the support email address of the configuration,
  // so a check compares only this start.
  deniedStart: 'Access to this page is limited to authorized users',
} as const;

// A user without the right to a template, by the kind of template and the
// action.
export function noTemplatePermission(
  action: 'view' | 'edit' | 'copy' | 'delete',
  template: 'evaluation' | 'rubric'
): string {
  return `Error: You do not have permission to ${action} this ${template}`;
}

// The Referer check (IPEER_ENFORCE_REFERRER) refused a request.
export const CSRF = {
  outsideApp:
    'iPeer could not complete your request. It looks like your request came from outside the app. ' +
    'This action must be done from within iPeer.',
} as const;

// The login page, after a wrong password or an unknown username.
export const LOGIN = {
  refused: 'Invalid Login Credentials',
} as const;

export const COURSE = {
  created: 'Course created!',
  createFailed: 'Add course failed.',
  updated: 'The course was updated successfully.',
  deleted: 'The course was deleted successfully.',
  // Move Group of Students with a course or survey that the form does not offer.
  importRefused: 'Error: Choose the courses and surveys from the lists.',
} as const;

export const GROUP = {
  added: 'The group was added successfully.',
  updated: 'The group was updated successfully.',
  deleted: 'The group was deleted successfully.',
} as const;

export const USER = {
  updated: 'User successfully updated!',
  notFound: 'Error: This user does not exist',
  imported: 'Import successful! See below for import details.',
  enrolled: 'User is successfully enrolled.',
  unenrolled: 'Student is successfully unenrolled!',
  alreadyEnrolled: 'Error: The student is already enrolled.',
  noEnrolPermission: 'Error: You do not have permission to enrol this user.',
  merged: 'The two accounts have successfully merged.',
  mergeDifferentRoles: 'Error: The users do not have the same role.',
  mergeSignedIn: 'Error: The secondary account is the currently logged in user.',
  mergeSameAccount: 'Error: No merger needed. The primary and secondary accounts are the same.',
} as const;

export const PROFILE = {
  updated: 'Your Profile Has Been Updated Successfully.',
  oldPasswordIncorrect: 'Old password is incorrect',
} as const;

export const PERMISSIONS = {
  updated: 'Permissions have been updated',
} as const;

export const UPLOAD = {
  noFile: 'Please select a file to upload.',
  wrongExtension: 'extension is not allowed.',
} as const;

// Shown next to the Import button, not as a flash message.
export const GROUP_IMPORT = {
  sentRecently:
    'Groups were just imported or synced for this course, possibly in another tab. ' +
    "To avoid duplicates, check the course's groups before you try again.",
} as const;

export const EVENT = {
  added: 'Add event successful!',
  addFailed: 'Add event failed.',
  edited: 'Edit event successful!',
  deleted: 'The event has been deleted successfully.',
  imported: (count: number) => `${count} event(s) were imported successfully.`,
} as const;

export const EMAIL = {
  cannotCancelSent: 'Cannot cancel: Email is already sent.',
} as const;

// The simple evaluation and rubric pages share these messages.
export const TEMPLATE = {
  addFailed: 'The evaluation was not added successfully.',
  inUse: (name: string) =>
    `Submissions had been made. ${name} cannot be edited. Please make a copy.`,
} as const;

export const SIMPLE_TEMPLATE = {
  added: 'The evaluation was added successfully.',
  updated: 'The simple evaluation was updated successfully.',
  deleted: 'The evaluation was deleted successfully.',
  // The app spells 'assosiated' this way.
  inUseNoDelete:
    'This evaluation is now in use, and can NOT be deleted. ' +
    'Please remove all the events assosiated with this evaluation first.',
} as const;

export const RUBRIC = {
  added: 'The rubric was added successfully.',
  updated: 'The rubric evaluation was updated successfully',
  deleted: 'The rubric was deleted successfully.',
} as const;

export const MIXEVAL = {
  saved: 'The mixed evaluation was saved successfully.',
  notSaved: 'Unable to save, please check below for error messages.',
  oneLevelScale: 'A Likert question needs at least two scale levels when Zero Mark is on.',
  removed: 'The Mixed Evaluation was removed successfully.',
  invalidId: 'Error: Invalid Mixeval ID.',
  inUse: (name: string) =>
    `${name} cannot be edited now that submissions have been made. Please make a copy.`,
  inUseNoDelete:
    'This evaluation is now in use, and can NOT be deleted. ' +
    'Please remove all the events associated with this evaluation first.',
} as const;

// The export of evaluation results.
export const EXPORT = {
  invalidType: 'Error: Invalid export type',
} as const;

// The student evaluation forms.
export const SUBMISSION = {
  submitted: 'Your Evaluation was submitted successfully.',
  mixevalSavedNotSubmitted:
    'Your answers have been saved. Please answer all the required questions before it can be considered submitted.',
  negativePoints:
    'One or more of your group members have negative points. Please use positive numbers.',
  // A save after a regroup while the form was open.
  groupChanged:
    'Your group changed while you filled in this form. Please check the members and save again.',
  // A save with ids that the form cannot post.
  invalidId: 'Error: Invalid Id',
} as const;

// The message of a saved rubric section. It says what is left to do, as
// evaluations_controller.php builds it.
export function rubricSectionSaved(left: { comments?: boolean; submit?: boolean } = {}): string {
  const parts = [
    ...(left.comments ? ['some comments are missing'] : []),
    ...(left.submit
      ? ['you still have to submit the evaluation with the Submit button below']
      : []),
  ];
  return `Your evaluation has been saved${parts.length ? `, but ${parts.join(' and ')}` : ''}.`;
}
