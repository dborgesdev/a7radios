import { spawnSync } from 'node:child_process'
import { createHash } from 'node:crypto'
import { existsSync, lstatSync, mkdirSync, mkdtempSync, readFileSync, realpathSync, renameSync, rmSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = fileURLToPath(new URL('../', import.meta.url))
const plugin = 'wordpress/plugins/a7-radios'
const project = 'A7 Rádios On-Line'
const php = process.env.A7_PHP ?? 'php'

function run(command, args, capture = false) {
  const result = spawnSync(command, args, {
    cwd: root,
    env: { ...process.env, GIT_OPTIONAL_LOCKS: '0' },
    encoding: 'utf8',
    stdio: capture ? ['ignore', 'pipe', 'inherit'] : 'inherit',
  })
  if (result.error || result.status !== 0) {
    throw new Error('Falhou: ' + command + ' ' + args.join(' '), { cause: result.error })
  }
  return capture ? result.stdout.trim() : ''
}

const git = (...args) => run('git', args, true)
const read = path => readFileSync(join(root, path), 'utf8')
const sha256 = data => createHash('sha256').update(data).digest('hex')

export function verifySource(query, version) {
  const branch = query('branch', '--show-current')
  if (branch !== 'main') throw new Error('Release definitivo exige a branch main.')
  if (query('status', '--porcelain=v1', '--untracked-files=all', '--ignore-submodules=none')) {
    throw new Error('Release definitivo exige árvore limpa, inclusive arquivos não rastreados.')
  }
  const sha = query('rev-parse', '--verify', 'HEAD')
  if (!/^[a-f0-9]{40}$/.test(sha)) throw new Error('SHA de origem inválido.')
  const origin = query('remote', 'get-url', 'origin')
  if (!/^(?:https:\/\/github\.com\/|git@github\.com:|ssh:\/\/git@github\.com\/)dborgesdev\/a7radios(?:\.git)?$/i.test(origin)) {
    throw new Error('origin deve apontar para dborgesdev/a7radios no GitHub.')
  }
  if (version === '2.3.1') {
    throw new Error('A versão 2.3.1 já foi publicada antes da adoção de tags de release.')
  }
  const tag = 'refs/tags/v' + version
  const refs = new Map(query('ls-remote', '--refs', 'origin', 'refs/heads/main', tag)
    .split('\n').filter(Boolean).map(line => line.trim().split('\t').reverse()))
  if (refs.get('refs/heads/main') !== sha) {
    throw new Error('HEAD não coincide com a main consultada no GitHub.')
  }
  if (refs.has(tag) || query('tag', '--list', 'v' + version)) {
    throw new Error('Versão já reservada por uma tag. Use uma versão inédita.')
  }
  return { branch, sha }
}

function runPnpm(...args) {
  const executable = process.env.npm_execpath
  if (!executable) throw new Error('Execute por pnpm release.')
  if (/\.(?:cjs|mjs|js)$/i.test(executable)) run(process.execPath, [executable, ...args])
  else run(executable, args)
}

async function release() {
  const pluginVersion = /^ \* Version: (\d+\.\d+\.\d+)\s*$/m.exec(read(plugin + '/a7-radios.php'))?.[1]
  if (!pluginVersion) throw new Error('O cabeçalho do plugin deve declarar uma versão numérica X.Y.Z.')
  const version = JSON.parse(read('package.json')).version
  const expectedPlugin = { '2.7.1': '2.7.0', '2.8.1': '2.8.0', '2.8.2': '2.8.0', '2.9.1': '2.9.0' }[version]
  const frontendOnly = expectedPlugin !== undefined && pluginVersion === expectedPlugin
  if ((expectedPlugin ?? version) !== pluginVersion) throw new Error('Versão do frontend diverge do plugin.')
  const source = verifySource(git, version)
  const destination = join(root, 'release', 'definitivos', version)
  if (existsSync(destination)) throw new Error('Já existe um conjunto definitivo para esta versão.')

  for (const file of ['.env', '.env.local', '.env.production', '.env.production.local']) {
    if (existsSync(join(root, file)) && !git('ls-files', '--', file)) {
      throw new Error('O build encontra um arquivo de ambiente local não rastreado: ' + file)
    }
  }
  if (Object.keys(process.env).some(key => /^VITE_/i.test(key))) {
    throw new Error('Remova as variáveis VITE_ da sessão antes do build definitivo.')
  }

  const origin = process.env.A7_TEST_ORIGIN ?? ''
  if (!frontendOnly && !/^http:\/\/(?:127\.0\.0\.1|localhost):\d+$/.test(origin)) {
    throw new Error('Configure A7_TEST_ORIGIN para o WordPress local descartável da suíte de integração.')
  }

  const pluginFiles = git('ls-files', '--', plugin).split('\n').filter(Boolean)
  if (!pluginFiles.includes(plugin + '/a7-radios.php')) throw new Error('Plugin ausente do índice.')
  for (const file of pluginFiles) {
    if (!lstatSync(join(root, file)).isFile()) throw new Error('Entrada de plugin não regular: ' + file)
  }
  run(php, ['-r', 'exit(PHP_VERSION_ID >= 80200 && class_exists("ZipArchive") ? 0 : 1);'])
  for (const file of pluginFiles.filter(file => file.endsWith('.php'))) run(php, ['-l', file])

  if (existsSync(join(root, 'dist')) && lstatSync(join(root, 'dist')).isSymbolicLink()) {
    throw new Error('dist deve ser um diretório local, sem link simbólico.')
  }
  run(process.execPath, ['--test', 'scripts/release.test.mjs'])
  runPnpm('install', '--frozen-lockfile')
  runPnpm('lint')
  runPnpm('build')
  const builtAt = new Date().toISOString()
  const manifest = JSON.parse(read('dist/.vite/manifest.json'))
  const entry = manifest['index.html']
  if (!entry?.isEntry || typeof entry.file !== 'string' || !Array.isArray(entry.css) || !entry.css.length) {
    throw new Error('Manifesto Vite sem entrada principal JS/CSS.')
  }
  const html = read('dist/index.html')
  for (const asset of [entry.file, ...entry.css]) {
    if (!/^assets\/[\w.-]+\.(?:js|css)$/.test(asset) || !html.includes('/' + asset) || !existsSync(join(root, 'dist', asset))) {
      throw new Error('Asset inconsistente entre HTML e manifesto: ' + asset)
    }
  }
  if (read('dist/.htaccess') !== read('public/.htaccess')) throw new Error('Regras Apache do build divergem da fonte.')

  if (!frontendOnly) {
    for (const file of pluginFiles) {
      const installed = join(root, process.env.A7_TEST_LOCAL_DIR ?? '.local',
        'www/app/wp-content/plugins/a7-radios', file.slice(plugin.length + 1))
      if (!existsSync(installed) || sha256(readFileSync(installed)) !== sha256(readFileSync(join(root, file)))) {
        throw new Error('Instale o plugin da árvore atual no WordPress local antes da suíte: ' + file)
      }
    }
    const response = await fetch(origin + '/', { redirect: 'error', signal: AbortSignal.timeout(5000) })
    if (!response.ok || !(await response.text()).includes('/' + entry.file)) {
      throw new Error('WordPress local não entrega o bundle recém-gerado. Confira A7R_FRONTEND_DIR.')
    }
    for (const asset of [entry.file, ...entry.css]) {
      const result = await fetch(origin + '/' + asset, { redirect: 'error', signal: AbortSignal.timeout(5000) })
      if (!result.ok || sha256(Buffer.from(await result.arrayBuffer())) !== sha256(readFileSync(join(root, 'dist', asset)))) {
        throw new Error('O servidor local não entrega o asset recém-gerado: ' + asset)
      }
    }
    run(process.execPath, ['scripts/test-local.mjs'])
  }

  const local = join(root, '.local')
  mkdirSync(local, { recursive: true })
  const staging = mkdtempSync(join(local, 'release-'))
  try {
    const manifest = { project, version, commit: source.sha, branch: source.branch, builtAt, workingTree: 'clean' }
    writeFileSync(join(staging, 'inputs.json'), JSON.stringify({ pluginFiles, manifest }))
    run(php, ['scripts/package-release.php', staging])
    const current = verifySource(git, version)
    if (current.sha !== source.sha) throw new Error('A referência mudou durante a geração do release.')
    mkdirSync(dirname(destination), { recursive: true })
    renameSync(join(staging, 'output'), destination)
    console.log('Release gerado: ' + destination)
  } finally {
    rmSync(staging, { recursive: true, force: true })
  }
}

if (process.argv[1] && existsSync(process.argv[1]) && realpathSync(resolve(process.argv[1])) === realpathSync(fileURLToPath(import.meta.url))) {
  release().catch(error => { console.error('Release recusado. ' + error.message); process.exitCode = 1 })
}
