'use strict';
const assert = require('node:assert/strict');
const {checkPair} = require('../game/scripts/base/password-feedback.js');
const cases = [
    ['', '', true, 'empty'], ['', '', false, 'length'], ['a'.repeat(14), 'a'.repeat(14), false, 'length'],
    ['a'.repeat(15), 'a'.repeat(15), false, 'match'], ['a'.repeat(128), 'a'.repeat(128), false, 'match'],
    ['a'.repeat(129), 'a'.repeat(129), false, 'length'], ['a'.repeat(15), '', true, 'mismatch'],
    ['a'.repeat(15), 'b'.repeat(15), false, 'mismatch'], ['😀'.repeat(15), '😀'.repeat(15), false, 'match'],
    ['a'.repeat(14)+' ', 'a'.repeat(14)+' ', false, 'match'], ['a'.repeat(14)+' ', 'a'.repeat(14), false, 'mismatch'],
    ['a'.repeat(15)+'\0', 'a'.repeat(15)+'\0', false, 'length'], ['', 'a'.repeat(15), true, 'length']
];
cases.forEach(([first, repeat, optional, expected], index) => {
    assert.equal(checkPair(first, repeat, optional), expected);
    console.log(`OK: Password feedback case ${index+1} (${expected})`);
});
console.log('TEST 2D1 PASSWORD FEEDBACK PASSED');
