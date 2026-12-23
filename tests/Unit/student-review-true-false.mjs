import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

globalThis.mintLmsStudent = { i18n: {} };
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const source = fs.readFileSync(path.join(root, 'assets/src/student.js'), 'utf8');
const start = source.indexOf('buildReviewOptionRows(item)');
const end = source.indexOf('questionTitle(id)', start);
assert.ok(start > 0 && end > start, 'buildReviewOptionRows not found');

const method = source.slice(start, end).replace(/,\s*$/, '');
const factory = new Function(
  `return {
    questions: [],
    questionById(id) {
      return this.questions.find((question) => Number(question.id) === Number(id)) || null;
    },
    asAnswerList(value) {
      if (value == null || value === '') return [];
      if (Array.isArray(value)) return value.map((entry) => String(entry));
      return [String(value)];
    },
    ${method}
  };`
);
const review = factory();

review.questions = [
  {
    id: 1,
    type: 'true_false',
    options: ['Ice is a gas.', 'Water is dry.'],
  },
];
const allFalse = review.buildReviewOptionRows({
  id: 1,
  type: 'true_false',
  given: [],
  correctAnswer: [],
  correct: true,
});
assert.equal(allFalse.length, 2);
assert.match(allFalse[0].label, /False/);
assert.match(allFalse[1].label, /False/);
assert.equal(allFalse[0].isRight, true);
assert.equal(allFalse[1].isRight, true);

review.questions = [
  {
    id: 2,
    type: 'true_false',
    options: ['Ice is a gas.'],
  },
];
const classic = review.buildReviewOptionRows({
  id: 2,
  type: 'true_false',
  given: [],
  correctAnswer: [],
  correct: true,
});
assert.deepEqual(
  classic.map((row) => row.label),
  ['True', 'False']
);
assert.equal(classic[0].isRight, false);
assert.equal(classic[1].isRight, true);
assert.equal(classic[1].selected, true);

console.log('student review true/false checks passed');
