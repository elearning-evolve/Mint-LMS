import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const source = fs.readFileSync(path.join(root, 'assets/src/student.js'), 'utf8');
const template = fs.readFileSync(path.join(root, 'templates/student/quiz.php'), 'utf8');

function extractMethod(name) {
  const start = source.indexOf(`\n    ${name}(`);
  assert.ok(start >= 0, `${name} not found`);
  const bodyStart = source.indexOf('{', start);
  let depth = 0;
  for (let i = bodyStart; i < source.length; i += 1) {
    if (source[i] === '{') depth += 1;
    if (source[i] === '}') {
      depth -= 1;
      if (depth === 0) return source.slice(bodyStart, i + 1);
    }
  }
  throw new Error(`${name} body not closed`);
}

const resultTitle = new Function(`return function resultTitle() ${extractMethod('resultTitle')}`)();
const mintLmsStudent = {
  i18n: {
    quizPending: 'Submitted. Essay answers need grading.',
    quizPassed: 'Quiz passed! You can now mark this lesson complete.',
    quizPassedOnly: 'Quiz passed.',
    quizFailed: 'Quiz not passed.',
    quizPreviewPassed: 'Preview passed. This attempt was not saved.',
  },
};
globalThis.mintLmsStudent = mintLmsStudent;

const mixed = {
  pendingEssay: true,
  hasPassed: false,
  previewMode: false,
  review: [{ pending: false }, { pending: true }],
  resultTitle,
};
assert.equal(mixed.resultTitle(), 'Submitted. Essay answers need grading.');

const failed = { ...mixed, pendingEssay: false, review: [{ pending: false }] };
assert.equal(failed.resultTitle(), 'Quiz not passed.');

const passedOpen = { ...failed, hasPassed: true, lessonComplete: false };
assert.equal(passedOpen.resultTitle(), 'Quiz passed! You can now mark this lesson complete.');

const passedDone = { ...failed, hasPassed: true, lessonComplete: true };
assert.equal(passedDone.resultTitle(), 'Quiz passed.');

assert.match(template, /lessonComplete \? \(mintLmsStudent\.i18n\.quizPassedOnly/);
console.log('student quiz result title checks passed');
