import assert from 'node:assert/strict'
import test from 'node:test'
import { verifySource } from './release.mjs'

const sha = 'a'.repeat(40)
const main = sha + '\trefs/heads/main'
function git(overrides = {}) {
  const values = { branch: 'main', status: '', 'rev-parse': sha, remote: 'https://github.com/dborgesdev/a7radios.git', 'ls-remote': main, tag: '', ...overrides }
  return (...args) => {
    assert.ok(Object.hasOwn(values, args[0]), 'Consulta inesperada: ' + args.join(' '))
    return values[args[0]]
  }
}

test('exige main e deixa de consultar o Git após a recusa', () => {
  assert.throws(() => verifySource((action) => {
    assert.equal(action, 'branch')
    return 'feat/player-metadados'
  }, '2.3.2'), /branch main/)
})

test('recusa uma main com mudanças rastreadas ou não rastreadas', () => {
  for (const status of [' M src/player.tsx', '?? arquivo-local.txt', 'M  AGENTS.md']) {
    assert.throws(() => verifySource(git({ status }), '2.3.2'), /árvore limpa/)
  }
})

test('recusa divergência ou indisponibilidade da main remota', () => {
  assert.throws(() => verifySource(git({ 'ls-remote': '' }), '2.3.2'), /main consultada/)
  assert.throws(() => verifySource(git({ 'ls-remote': 'b'.repeat(40) + '\trefs/heads/main' }), '2.3.2'), /main consultada/)
  assert.throws(() => verifySource((...args) => {
    if (args[0] === 'ls-remote') throw new Error('Rede indisponível')
    return git()(...args)
  }, '2.3.2'), /Rede indisponível/)
})

test('recusa remoto de outro projeto e versões já reservadas', () => {
  assert.throws(() => verifySource(git(), '2.3.1'), /já foi publicada/)
  assert.throws(() => verifySource(git({ remote: 'https://github.com/outro/a7radios' }), '2.3.2'), /origin deve/)
  assert.throws(() => verifySource(git({ 'ls-remote': main + '\n' + sha + '\trefs/tags/v2.3.2' }), '2.3.2'), /Versão já reservada/)
  assert.throws(() => verifySource(git({ tag: 'v2.3.2' }), '2.3.2'), /Versão já reservada/)
})

test('aceita SHA completo na main limpa e sincronizada', () => {
  assert.deepEqual(verifySource(git(), '2.3.2'), { branch: 'main', sha })
})
