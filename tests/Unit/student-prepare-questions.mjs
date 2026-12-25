import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const source = fs.readFileSync(path.join(root, 'assets/src/student.js'), 'utf8');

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
  'prepareQuestions',
  'prepareQuestion',
  'shuffledOptionOrder',
  'reorderOptionFields',
].map((name) => extractMethod(name));

const factory = new Function(
  `return {
    settings: { randomizeAnswers: true, randomizeOrder: false },
    ${methods.join(',\n    ')}
  };`
);

const quiz = factory();
Math.random = () => 0;
const original = {
  id: 9,
  type: 'mcq',
  options: ['Alpha text', 'Image only A', 'Beta text', 'Image only B'],
  optionImages: ['', '<img alt="A">', '', '<img alt="B">'],
  optionImageOnly: [false, true, false, true],
  optionMedia: [0, 11, 0, 22],
  allowHtml: [false, true, false, true],
};

const prepared = quiz.prepareQuestions([original])[0];
assert.equal(prepared.options.length, original.options.length);
assert.notDeepEqual(prepared.options, original.options);

const byOption = new Map(
  original.options.map((option, index) => [
    option,
    {
      image: original.optionImages[index],
      imageOnly: original.optionImageOnly[index],
      media: original.optionMedia[index],
      allowHtml: original.allowHtml[index],
    },
  ])
);

prepared.options.forEach((option, index) => {
  const expected = byOption.get(option);
  assert.ok(expected, `unexpected option ${option}`);
  assert.equal(prepared.optionImages[index], expected.image);
  assert.equal(prepared.optionImageOnly[index], expected.imageOnly);
  assert.equal(prepared.optionMedia[index], expected.media);
  assert.equal(prepared.allowHtml[index], expected.allowHtml);
});

// Grading stays on the option value, not the shuffled index.
const chosen = prepared.options.find((option) => option === 'Alpha text');
assert.equal(chosen, 'Alpha text');

console.log('student prepare questions checks passed');
