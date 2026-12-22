import { useEffect, useState, useSyncExternalStore } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import {
  endDiagnostic, exportDiagnostic, getSnapshot, markDiagnostic, parameter,
  subscribe, syncDiagnostic,
} from './playbackDiagnostic'

function duration(ms: number) {
  const seconds = Math.floor(ms / 1000)
  const minutes = Math.floor(seconds / 60)
  return `${minutes} min ${seconds % 60} s`
}

const button = 'min-h-11 rounded-lg border border-stone-300 px-3 py-2 text-left font-semibold hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700'

export function PlaybackDiagnosticPanel() {
  const { pathname, search, hash, state } = useLocation()
  const navigate = useNavigate()
  const summary = useSyncExternalStore(subscribe, getSnapshot)
  const [exportFailed, setExportFailed] = useState(false)
  useEffect(() => { syncDiagnostic(search) }, [search])
  if (!summary) return null

  function end() {
    endDiagnostic()
    setExportFailed(false)
    const params = new URLSearchParams(search)
    if (!params.has(parameter)) return
    params.delete(parameter)
    navigate({ pathname, search: params.toString(), hash }, { replace: true, state })
  }

  return (
    <aside aria-label="Diagnóstico de reprodução" className="fixed right-3 bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-20 max-w-[calc(100%-1.5rem)] text-sm text-stone-900 [body:has(.player-bar)_&]:bottom-[calc(5.5rem+env(safe-area-inset-bottom))]">
      <details className="rounded-xl border border-stone-300 bg-white shadow-lg open:w-[22rem] max-w-full">
        <summary className="min-h-11 cursor-pointer rounded-xl px-3 py-3 font-semibold text-red-800 focus-visible:outline-2 focus-visible:outline-offset-2">
          Diagnóstico ativo
        </summary>
        <div className="max-h-[min(55dvh,26rem)] overflow-y-auto overscroll-contain border-t border-stone-200 p-3">
          <dl className="grid grid-cols-[1fr_auto] gap-x-3 gap-y-1 tabular-nums">
            <dt>Tempo de monitoramento</dt><dd>{duration(summary.monitoringMs)}</dd>
            <dt>Interrupções detectadas</dt><dd>{summary.interruptions}</dd>
            <dt>Tempo em buffering</dt><dd>{duration(summary.bufferingMs)}</dd>
            <dt>Reconexões solicitadas</dt><dd>{summary.reconnects}</dd>
          </dl>
          <p className="mt-3 text-xs text-stone-600">Os registros ficam nesta aba. Exporte o relatório antes de encerrar.</p>
          {summary.evictedEvents > 0 && (
            <p className="mt-2 text-xs text-red-800">{summary.evictedEvents} eventos antigos removidos pelo limite de armazenamento.</p>
          )}
          {summary.storageUnavailable && (
            <p className="mt-2 text-xs text-red-800">Falha ao salvar nesta aba. Exporte antes de recarregar.</p>
          )}
          <div className="mt-3 grid gap-2">
            <button type="button" className={button} onClick={markDiagnostic}>Registrar travamento</button>
            <button type="button" className={button} onClick={() => {
              try { exportDiagnostic(); setExportFailed(false) }
              catch { setExportFailed(true) }
            }}>Exportar diagnóstico</button>
            <button type="button" className={button + ' text-red-800'} onClick={end}>Encerrar diagnóstico</button>
          </div>
          <p className="mt-2 text-xs text-stone-600" role="status">
            {exportFailed ? 'Falha ao exportar o diagnóstico. Tente novamente.' :
              summary.manualMarks > 0 ? `Travamentos marcados: ${summary.manualMarks}` : ''}
          </p>
        </div>
      </details>
    </aside>
  )
}
