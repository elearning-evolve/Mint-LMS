import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const source = fs.readFileSync(path.join(root, 'assets/src/builder.js'), 'utf8');

function extractMethod(name) {
  const startToken = `\n    ${name}(`;
  const start = source.indexOf(startToken);
  assert.ok(start >= 0, `${name} not found`);
  const bodyStart = source.indexOf('{', start);
  let depth = 0;
  for (let i = bodyStart; i < source.length; i += 1) {
    const char = source[i];
    if (char === '{') depth += 1;
    if (char === '}') {
      depth -= 1;
      if (depth === 0) {
        return source.slice(start + 1, i + 1);
      }
    }
  }
  throw new Error(`${name} body not closed`);
}

const methods = [
  'isBlankQuestionPrompt',
  'normalizeQuestionType',
  'loadedQuestionOptions',
  'extractCorrectAnswers',
  'trueFalseCorrectAnswers',
  'normalizeExtraTfList',
  'normalizeQuestionSettings',
  'normalizeActiveQuestion',
  'normalizeMintContentStatus',
  'emptyQuizSettings',
  'emptyQuizState',
  'mergeQuizSettings',
  'normalizeQuiz',
  'syncTfCorrectAnswers',
]
  .map((name) => extractMethod(name))
  .join(',\n');

const builder = new Function(`return { ${methods} };`)();

function savePayload(question) {
  const type = builder.normalizeQuestionType(question.type);
  const keptIndexes = [];
  if (type !== 'essay') {
    (question.options || []).forEach((option, index) => {
      if (String(option || '').trim()) keptIndexes.push(index);
    });
  }
  const options = keptIndexes.map((index) => question.options[index]);
  let correctAnswer = question.correctAnswer || '';
  if (type === 'true_false') {
    builder.syncTfCorrectAnswers(question);
    correctAnswer = Array.isArray(question.correctAnswers) ? question.correctAnswers : [];
  } else if (type === 'mcq') {
    correctAnswer = question.correctAnswer;
  }
  return { type, options, correctAnswer };
}

function openSyncSave(apiQuestion) {
  const quiz = builder.normalizeQuiz({
    id: 9,
    title: 'Quiz',
    questions: [apiQuestion],
  });
  const opened = builder.normalizeActiveQuestion(quiz.questions[0]);
  const synced = {
    ...quiz.questions[0],
    ...opened,
  };
  return {
    opened,
    saved: savePayload(synced),
  };
}

const classic = {
  id: 72350,
  type: 'true_false',
  prompt: 'Water boils at 100 C at sea level.',
  options: ['Water boils at 100 C at sea level.'],
  correctAnswer: '["Water boils at 100 C at sea level."]',
  correctAnswers: [],
  settings: {},
};
const classicResult = openSyncSave(classic);
assert.deepEqual(classicResult.opened.options, classic.options);
assert.deepEqual(classicResult.opened.correctAnswers, classic.options);
assert.deepEqual(classicResult.saved.options, classic.options);
assert.deepEqual(classicResult.saved.correctAnswer, classic.options);

const legacyClassic = {
  ...classic,
  correctAnswer: 'true',
  correctAnswers: ['true'],
};
const legacyResult = openSyncSave(legacyClassic);
assert.deepEqual(legacyResult.opened.options, classic.options);
assert.deepEqual(legacyResult.opened.correctAnswers, classic.options);
assert.deepEqual(legacyResult.saved.options, classic.options);
assert.deepEqual(legacyResult.saved.correctAnswer, classic.options);

const allFalse = {
  id: 72351,
  type: 'true_false',
  prompt: 'Mark each statement.',
  options: ['Ice is a gas.', 'Water is dry.'],
  correctAnswer: '[]',
  correctAnswers: [],
  settings: {},
};
const allFalseResult = openSyncSave(allFalse);
assert.deepEqual(allFalseResult.opened.options, allFalse.options);
assert.deepEqual(allFalseResult.opened.correctAnswers, []);
assert.deepEqual(allFalseResult.opened.settings.tfFlags, ['false', 'false']);
assert.deepEqual(allFalseResult.saved.options, allFalse.options);
assert.deepEqual(allFalseResult.saved.correctAnswer, []);

const mcq = {
  id: 72352,
  type: 'mcq',
  prompt: 'Pick one',
  options: ['Alpha', 'Beta'],
  correctAnswer: 'Alpha',
  settings: {},
};
const mcqResult = openSyncSave(mcq);
assert.deepEqual(mcqResult.opened.options, mcq.options);
assert.equal(mcqResult.opened.correctAnswer, 'Alpha');
assert.deepEqual(mcqResult.saved.options, mcq.options);
assert.equal(mcqResult.saved.correctAnswer, 'Alpha');

const selectStart = source.indexOf('async selectQuestion(');
const selectEnd = source.indexOf('resolveQuestionAttachQuizId(', selectStart);
assert.ok(selectStart > 0 && selectEnd > selectStart, 'selectQuestion not found');
const selectBody = source.slice(selectStart, selectEnd);
assert.equal(selectBody.includes('saveQuizQuestion'), false);
assert.equal(selectBody.includes('saveActiveQuestion'), false);
assert.equal(selectBody.includes('saveQuestionTitleOnly'), false);

console.log('builder question load checks passed');
