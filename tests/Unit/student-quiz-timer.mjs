import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const source = fs.readFileSync(path.join(root, 'assets/src/student.js'), 'utf8');

function extractMethod(name) {
  const startToken = `\n    ${name}(`;
  const asyncToken = `\n    async ${name}(`;
  const start = source.indexOf(startToken) >= 0 ? source.indexOf(startToken) : source.indexOf(asyncToken);
  assert.ok(start >= 0, `${name} not found`);
  const bodyStart = source.indexOf('{', start);
  let depth = 0;
  for (let i = bodyStart; i < source.length; i += 1) {
    const char = source[i];
    if (char === '{') depth += 1;
    if (char === '}') {
      depth -= 1;
      if (depth === 0) {
        return source.slice(bodyStart, i + 1);
      }
    }
  }
  throw new Error(`${name} body not closed`);
}

const init = extractMethod('init');
const startQuiz = extractMethod('startQuiz');
const retry = extractMethod('retry');
const beginAttempt = extractMethod('beginAttempt');

assert.equal(init.includes('this.startTimer('), false, 'page load must not start the timer');
assert.equal(init.includes('/start'), false, 'page load must not call the quiz start endpoint');
assert.ok(startQuiz.includes("mint-lms-quiz-start"), 'Start Quiz click starts the attempt');
assert.ok(beginAttempt.includes('this.startTimer('), 'Start Quiz starts the countdown');
assert.ok(retry.includes('this.beginAttempt(true)'), 'Restart Quiz starts a fresh timer');

console.log('student quiz timer checks passed');
