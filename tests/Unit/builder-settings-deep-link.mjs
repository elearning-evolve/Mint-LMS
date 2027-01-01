import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const source = fs.readFileSync(path.join(root, 'assets/src/builder.js'), 'utf8');

assert.ok(
  source.includes("bootSettings === 'quiz' || bootSettings === 'lesson'"),
  'boot reads settings=quiz and settings=lesson'
);
assert.ok(
  source.includes("bootView === 'settings' && !itemSettings"),
  'view=settings opens Course settings only when no item settings flag is present'
);
assert.ok(source.includes("settings === 'quiz' && this.lessonQuiz?.id"), 'settings=quiz restores Quiz settings');
assert.ok(source.includes("settings === 'lesson' && this.selectedLesson?.id"), 'settings=lesson restores Lesson settings');

console.log('builder settings deep link checks passed');
