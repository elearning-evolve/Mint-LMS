import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const source = fs.readFileSync(path.join(root, 'assets/src/student.js'), 'utf8');
const template = fs.readFileSync(path.join(root, 'templates/student/quiz.php'), 'utf8');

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
const startTimer = extractMethod('startTimer');
const formatTimer = extractMethod('formatTimer');
const syncTimerDisplay = extractMethod('syncTimerDisplay');

assert.equal(init.includes('this.startTimer('), false, 'page load must not start the timer');
assert.equal(init.includes('/start'), false, 'page load must not call the quiz start endpoint');
assert.ok(startQuiz.includes("mint-lms-quiz-start"), 'Start Quiz click starts the attempt');
assert.ok(beginAttempt.includes('this.startTimer('), 'Start Quiz starts the countdown');
assert.equal(startTimer.includes('restart'), false, 'start request must not send a restart flag');
assert.ok(retry.includes('this.beginAttempt()'), 'Restart Quiz asks the server for the next start');
assert.ok(syncTimerDisplay.includes('timerDeadlineAt'), 'countdown reads the server deadline');
assert.ok(startTimer.includes('setInterval'), 'countdown ticks');
assert.ok(template.includes('aria-live="polite"'), 'countdown announces politely');
assert.ok(template.includes('x-text="timerLabel"'), 'countdown renders the remaining time');
assert.ok(template.includes('quizTimeRanOut'), 'result card shows Time ran out as a notice');
assert.ok(template.includes('attemptsUsedNotice()'), 'result card shows the attempts notice');
assert.ok(template.includes('The clock starts when you press Start Quiz.'), 'timed quiz explains when the clock starts');

const format = new Function(`return function formatTimer() ${formatTimer}`)();
const rendered = format.call({ timerSeconds: 65 });
assert.equal(rendered, '01:05', 'countdown renders a mm:ss value');
assert.notEqual(rendered, '', 'countdown is not empty');

console.log('student quiz timer checks passed');
