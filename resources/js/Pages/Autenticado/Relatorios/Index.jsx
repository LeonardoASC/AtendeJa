import React, { useMemo, useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router } from '@inertiajs/react';
import { motion } from 'framer-motion';
import {
    DocumentArrowDownIcon,
    FunnelIcon,
    MagnifyingGlassIcon,
    TicketIcon,
    CheckCircleIcon,
    ClockIcon,
    XCircleIcon,
    Squares2X2Icon,
    ChartBarIcon,
    ViewColumnsIcon,
    ComputerDesktopIcon,
} from '@heroicons/react/24/outline';

const STATUS_STYLES = {
    aguardando: { label: 'Aguardando', cls: 'bg-yellow-500/20 text-yellow-300' },
    atendendo: { label: 'Atendendo', cls: 'bg-blue-500/20 text-blue-300' },
    atendida: { label: 'Atendida', cls: 'bg-green-500/20 text-green-300' },
    cancelada: { label: 'Cancelada', cls: 'bg-red-500/20 text-red-300' },
};

const inputCls =
    'rounded-xl border border-white/10 bg-white/5 px-3 py-2 text-sm text-white placeholder:text-neutral-500 focus:border-cyan-400/60 focus:outline-none';
const labelCls = 'text-xs font-medium uppercase tracking-wide text-neutral-400';
const selectCls =
    'rounded-xl border border-white/10 bg-neutral-900 px-3 py-2 text-sm text-white focus:border-cyan-400/60 focus:outline-none';

function formatTempo(totalSeconds) {
    if (totalSeconds === null || totalSeconds === undefined || totalSeconds === '') return '-';
    const s = Math.max(0, Math.floor(Number(totalSeconds) || 0));
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const seg = s % 60;

    if (h > 0) return m > 0 ? `${h}h ${m}min` : `${h}h`;
    if (m > 0) return `${m} min`;
    return `${seg} seg`;
}

const formatDate = (d) =>
    d
        ? new Date(d).toLocaleString('pt-BR', {
            day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit',
        })
        : '-';

const formatCpf = (cpf) => (cpf ? cpf.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4') : '-');

const pct = (part, total) => (total > 0 ? Math.round((part / total) * 100) : 0);

function StatCard({ icon: Icon, label, value, hint, accent, delay = 0 }) {
    return (
        <motion.div
            initial={{ opacity: 0, y: 10 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ delay }}
            className="rounded-2xl bg-white/5 p-4 ring-1 ring-white/10 backdrop-blur"
        >
            <div className="flex items-center justify-between">
                <p className="text-xs font-semibold uppercase tracking-wide text-neutral-400">{label}</p>
                <span className={`rounded-xl p-2 ${accent}`}>
                    <Icon className="h-5 w-5" />
                </span>
            </div>
            <p className="mt-2 text-2xl font-bold tabular-nums text-white">{value}</p>
            {hint && <p className="mt-1 text-xs text-neutral-500">{hint}</p>}
        </motion.div>
    );
}

function BarList({ items, total, color, renderExtra, empty }) {
    if (!items?.length) {
        return <p className="py-6 text-center text-sm text-neutral-500">{empty}</p>;
    }
    const max = Math.max(...items.map((i) => i.total), 1);
    return (
        <ul className="space-y-3">
            {items.map((item) => (
                <li key={item.id ?? item.nome}>
                    <div className="mb-1 flex items-baseline justify-between gap-3 text-sm">
                        <span className="truncate text-neutral-200" title={item.nome}>{item.nome}</span>
                        <span className="shrink-0 tabular-nums text-neutral-300">
                            <span className="font-semibold text-white">{item.total}</span>
                            <span className="ml-1 text-xs text-neutral-500">({pct(item.total, total)}%)</span>
                        </span>
                    </div>
                    <div className="h-2 overflow-hidden rounded-full bg-white/5">
                        <div
                            className={`h-full rounded-full ${color} transition-all duration-500`}
                            style={{ width: `${(item.total / max) * 100}%` }}
                        />
                    </div>
                    {renderExtra && <div className="mt-1 text-xs text-neutral-500">{renderExtra(item)}</div>}
                </li>
            ))}
        </ul>
    );
}

export default function Relatorios({ senhas, filters = {}, availableColumns = [], metricas = {}, tiposAtendimento = [], guiches = [] }) {
    const [form, setForm] = useState({
        busca: filters.busca || '',
        tipo_atendimento_id: filters.tipo_atendimento_id || '',
        guiche_id: filters.guiche_id || '',
        status: filters.status || '',
        from: filters.from || '',
        to: filters.to || '',
    });
    const [perPage, setPerPage] = useState(filters.per_page || 25);
    const [showColumns, setShowColumns] = useState(false);

    const allKeys = useMemo(() => availableColumns.map((c) => c.key), [availableColumns]);
    const [visibleColumns, setVisibleColumns] = useState(filters.columns?.length ? filters.columns : allKeys);

    const columnDefs = {
        codigo: { header: 'Senha', render: (s) => <span className="font-mono font-semibold text-white">{s.codigo || `#${s.id}`}</span> },
        nome: { header: 'Nome', render: (s) => <span className="text-white">{s.nome || '-'}</span> },
        cpf: { header: 'CPF', render: (s) => formatCpf(s.cpf) },
        tipo: { header: 'Tipo', render: (s) => s.tipo_atendimento?.nome || '-' },
        status: {
            header: 'Status',
            render: (s) => {
                const st = STATUS_STYLES[s.status] || { label: s.status || '-', cls: 'bg-white/10 text-neutral-300' };
                return <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ${st.cls}`}>{st.label}</span>;
            },
        },
        guiche: { header: 'Guichê', render: (s) => s.guiche?.nome || '-' },
        atendente: { header: 'Atendente', render: (s) => s.atendente_nome || '-' },
        criado_em: { header: 'Criado em', render: (s) => formatDate(s.created_at) },
        tempo: { header: 'Tempo', render: (s) => formatTempo(s.tempo_atendimento) },
    };

    const columns = availableColumns.filter((c) => visibleColumns.includes(c.key) && columnDefs[c.key]);

    const params = (extra = {}) => {
        const p = { ...form, per_page: perPage, columns: visibleColumns, ...extra };
        Object.keys(p).forEach((k) => (p[k] === '' || p[k] === null || p[k] === undefined) && delete p[k]);
        return p;
    };

    const submit = (extra = {}) =>
        router.get(route('relatorio.index'), params(extra), { preserveScroll: true, preserveState: true, replace: true });

    const limpar = () => {
        const vazio = { busca: '', tipo_atendimento_id: '', guiche_id: '', status: '', from: '', to: '' };
        setForm(vazio);
        router.get(route('relatorio.index'), { per_page: perPage, columns: visibleColumns }, { preserveScroll: true, preserveState: true, replace: true });
    };

    const set = (campo, valor) => setForm((prev) => ({ ...prev, [campo]: valor }));

    const setPeriodo = (dias) => {
        const hoje = new Date();
        const inicio = new Date();
        inicio.setDate(hoje.getDate() - (dias - 1));
        const iso = (d) => d.toLocaleDateString('en-CA');
        const novo = { ...form, from: iso(inicio), to: iso(hoje) };
        setForm(novo);
        router.get(route('relatorio.index'), params({ ...novo, page: 1 }), { preserveScroll: true, preserveState: true, replace: true });
    };

    const toggleColumn = (key) =>
        setVisibleColumns((prev) => (prev.includes(key) ? prev.filter((k) => k !== key) : [...prev, key]));

    const temFiltro = Object.values(form).some((v) => v !== '' && v !== null);
    const podeBaixarPdf = form.from && form.to;
    const pdfUrl = podeBaixarPdf ? route('relatorios.senhas.pdf', params()) : null;

    const total = metricas.total || 0;
    const atendidas = metricas.atendidas || 0;
    const emAndamento = (metricas.aguardando || 0) + (metricas.atendendo || 0);

    return (
        <AuthenticatedLayout>
            <Head title="Relatórios" />

            <div className="min-h-screen bg-gradient-to-br from-neutral-800 via-neutral-900 to-black py-12">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    {/* Cabeçalho */}
                    <header className="mb-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-white">Relatórios</h1>
                            <p className="max-w-md text-sm text-neutral-300/80">
                                Acompanhe os indicadores de atendimento e exporte relatórios filtrados em PDF.
                            </p>
                        </div>

                        <div className="flex flex-col items-start gap-1 sm:items-end">
                            <a
                                href={pdfUrl || undefined}
                                target="_blank"
                                rel="noopener noreferrer"
                                aria-disabled={!podeBaixarPdf}
                                onClick={(e) => !podeBaixarPdf && e.preventDefault()}
                                className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-medium ring-1 transition-colors ${podeBaixarPdf
                                    ? 'bg-purple-500/10 text-purple-300 ring-purple-400/20 hover:bg-purple-500/20'
                                    : 'cursor-not-allowed bg-white/5 text-neutral-500 ring-white/10'
                                    }`}
                            >
                                <DocumentArrowDownIcon className="h-5 w-5" />
                                Baixar PDF
                            </a>
                            {!podeBaixarPdf && (
                                <span className="text-xs text-neutral-500">Informe o período (De e Até) para exportar — máx. 90 dias.</span>
                            )}
                        </div>
                    </header>

                    {/* Filtros */}
                    <section className="mb-6 rounded-2xl bg-white/5 p-4 ring-1 ring-white/10 backdrop-blur sm:p-5">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <FunnelIcon className="h-5 w-5 text-cyan-300" />
                                <h2 className="text-sm font-semibold uppercase tracking-wide text-neutral-200">Filtros</h2>
                            </div>
                            <div className="flex flex-wrap gap-1">
                                {[
                                    { d: 1, l: 'Hoje' },
                                    { d: 7, l: '7 dias' },
                                    { d: 30, l: '30 dias' },
                                    { d: 90, l: '90 dias' },
                                ].map(({ d, l }) => (
                                    <button
                                        key={d}
                                        onClick={() => setPeriodo(d)}
                                        className="rounded-lg px-2.5 py-1 text-xs text-neutral-300 ring-1 ring-white/10 hover:bg-white/10 hover:text-white"
                                    >
                                        {l}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                submit({ page: 1 });
                            }}
                        >
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-12">
                                <label className="flex flex-col gap-1 sm:col-span-2 xl:col-span-6">
                                    <span className={labelCls}>Busca</span>
                                    <div className="relative">
                                        <MagnifyingGlassIcon className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-neutral-500" />
                                        <input
                                            type="text"
                                            value={form.busca}
                                            onChange={(e) => set('busca', e.target.value)}
                                            placeholder="Nome, CPF, senha, matrícula ou atendente"
                                            className={`${inputCls} w-full pl-9`}
                                        />
                                    </div>
                                </label>

                                <label className="flex flex-col gap-1 xl:col-span-2">
                                    <span className={labelCls}>Tipo de atendimento</span>
                                    <select value={form.tipo_atendimento_id} onChange={(e) => set('tipo_atendimento_id', e.target.value)} className={`${selectCls} w-full`}>
                                        <option value="">Todos os tipos</option>
                                        {tiposAtendimento.map((t) => (
                                            <option key={t.id} value={t.id}>{t.nome}</option>
                                        ))}
                                    </select>
                                </label>

                                <label className="flex flex-col gap-1 xl:col-span-2">
                                    <span className={labelCls}>Status</span>
                                    <select value={form.status} onChange={(e) => set('status', e.target.value)} className={`${selectCls} w-full`}>
                                        <option value="">Todos os status</option>
                                        {Object.entries(STATUS_STYLES).map(([k, v]) => (
                                            <option key={k} value={k}>{v.label}</option>
                                        ))}
                                    </select>
                                </label>

                                <label className="flex flex-col gap-1 xl:col-span-2">
                                    <span className={labelCls}>Guichê</span>
                                    <select value={form.guiche_id} onChange={(e) => set('guiche_id', e.target.value)} className={`${selectCls} w-full`}>
                                        <option value="">Todos os guichês</option>
                                        {guiches.map((g) => (
                                            <option key={g.id} value={g.id}>{g.nome}</option>
                                        ))}
                                    </select>
                                </label>

                                <label className="flex flex-col gap-1 xl:col-span-3">
                                    <span className={labelCls}>De</span>
                                    <input type="date" value={form.from} onChange={(e) => set('from', e.target.value)} className={`${inputCls} w-full [color-scheme:dark]`} />
                                </label>

                                <label className="flex flex-col gap-1 xl:col-span-3">
                                    <span className={labelCls}>Até</span>
                                    <input type="date" value={form.to} onChange={(e) => set('to', e.target.value)} className={`${inputCls} w-full [color-scheme:dark]`} />
                                </label>

                                <div className="flex flex-wrap items-end gap-2 sm:col-span-2 xl:col-span-6 xl:justify-end">
                                    {temFiltro && (
                                        <button
                                            type="button"
                                            onClick={limpar}
                                            className="rounded-xl bg-white/10 px-4 py-2 text-sm font-medium text-neutral-200 ring-1 ring-white/20 hover:bg-white/15"
                                        >
                                            Limpar
                                        </button>
                                    )}
                                    <button type="submit" className="rounded-xl bg-cyan-600/80 px-4 py-2 text-sm font-medium text-white hover:bg-cyan-600">
                                        Aplicar filtros
                                    </button>
                                </div>
                            </div>
                        </form>
                    </section>

                    {/* Métricas */}
                    <section className="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-5">
                        <StatCard icon={TicketIcon} label="Total" value={total} hint="senhas no filtro" accent="bg-cyan-500/15 text-cyan-300" />
                        <StatCard
                            icon={CheckCircleIcon}
                            label="Atendidas"
                            value={atendidas}
                            hint={`${pct(atendidas, total)}% do total`}
                            accent="bg-green-500/15 text-green-300"
                            delay={0.05}
                        />
                        <StatCard
                            icon={ClockIcon}
                            label="Em andamento"
                            value={emAndamento}
                            hint={`${metricas.aguardando || 0} aguardando · ${metricas.atendendo || 0} atendendo`}
                            accent="bg-yellow-500/15 text-yellow-300"
                            delay={0.1}
                        />
                        <StatCard
                            icon={XCircleIcon}
                            label="Canceladas"
                            value={metricas.canceladas || 0}
                            hint={`${pct(metricas.canceladas || 0, total)}% do total`}
                            accent="bg-red-500/15 text-red-300"
                            delay={0.15}
                        />
                        <StatCard
                            icon={Squares2X2Icon}
                            label="Serviços ativos"
                            value={metricas.servicos_ativos || 0}
                            hint={`de ${metricas.servicos_total || 0} cadastrados · tempo médio ${formatTempo(metricas.tempo_medio)}`}
                            accent="bg-purple-500/15 text-purple-300"
                            delay={0.2}
                        />
                    </section>

                    <section className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
                        <div className="rounded-2xl bg-white/5 p-5 ring-1 ring-white/10 backdrop-blur lg:col-span-2">
                            <div className="mb-4 flex items-center gap-2">
                                <ChartBarIcon className="h-5 w-5 text-cyan-300" />
                                <h2 className="text-sm font-semibold uppercase tracking-wide text-neutral-200">Atendimentos por tipo</h2>
                            </div>
                            <BarList
                                items={metricas.por_tipo}
                                total={total}
                                color="bg-cyan-400/70"
                                empty="Nenhum atendimento no filtro selecionado."
                                renderExtra={(i) => `${i.atendidas} atendidas · tempo médio ${formatTempo(i.tempo_medio)}`}
                            />
                        </div>

                        <div className="rounded-2xl bg-white/5 p-5 ring-1 ring-white/10 backdrop-blur">
                            <div className="mb-4 flex items-center gap-2">
                                <ComputerDesktopIcon className="h-5 w-5 text-cyan-300" />
                                <h2 className="text-sm font-semibold uppercase tracking-wide text-neutral-200">Por guichê</h2>
                            </div>
                            <BarList
                                items={metricas.por_guiche}
                                total={total}
                                color="bg-purple-400/70"
                                empty="Nenhuma senha vinculada a guichê."
                            />
                        </div>
                    </section>

                    {/* Tabela */}
                    <section>
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-lg font-semibold text-white">
                                Senhas
                                <span className="ml-2 rounded-full bg-white/10 px-2 py-0.5 text-xs font-medium text-neutral-300">
                                    {senhas?.total ?? 0}
                                </span>
                            </h2>
                            <div className="flex items-center gap-2">
                                <select
                                    value={perPage}
                                    onChange={(e) => {
                                        const n = parseInt(e.target.value, 10);
                                        setPerPage(n);
                                        submit({ per_page: n, page: 1 });
                                    }}
                                    className={`${selectCls} py-1.5`}
                                >
                                    {[10, 25, 50, 100].map((n) => (
                                        <option key={n} value={n}>{n} por página</option>
                                    ))}
                                </select>
                                <button
                                    onClick={() => setShowColumns((v) => !v)}
                                    className={`inline-flex items-center gap-1 rounded-xl px-3 py-1.5 text-sm ring-1 transition-colors ${showColumns
                                        ? 'bg-white/10 text-white ring-white/20'
                                        : 'text-neutral-300 ring-white/10 hover:bg-white/10'
                                        }`}
                                >
                                    <ViewColumnsIcon className="h-4 w-4" />
                                    Colunas
                                </button>
                            </div>
                        </div>

                        {showColumns && (
                            <div className="mb-3 rounded-2xl bg-white/5 p-4 ring-1 ring-white/10 backdrop-blur">
                                <div className="flex flex-wrap gap-2">
                                    {availableColumns.map((c) => {
                                        const on = visibleColumns.includes(c.key);
                                        return (
                                            <button
                                                key={c.key}
                                                onClick={() => toggleColumn(c.key)}
                                                className={`rounded-full px-3 py-1 text-xs font-medium ring-1 transition-colors ${on
                                                    ? 'bg-cyan-500/15 text-cyan-200 ring-cyan-400/30'
                                                    : 'text-neutral-500 ring-white/10 hover:text-neutral-300'
                                                    }`}
                                            >
                                                {c.label}
                                            </button>
                                        );
                                    })}
                                    <span className="mx-1 w-px bg-white/10" />
                                    <button onClick={() => setVisibleColumns(allKeys)} className="text-xs text-neutral-400 hover:text-white">
                                        Todas
                                    </button>
                                    <button onClick={() => setVisibleColumns([])} className="text-xs text-neutral-400 hover:text-white">
                                        Nenhuma
                                    </button>
                                </div>
                            </div>
                        )}

                        {!senhas?.data?.length ? (
                            <div className="rounded-2xl border border-dashed border-white/15 bg-white/5 p-10 text-center text-neutral-300 backdrop-blur">
                                Nenhuma senha encontrada para os filtros selecionados.
                            </div>
                        ) : (
                            <div className="overflow-hidden rounded-2xl border border-white/10 bg-white/5 shadow-2xl ring-1 ring-white/10 backdrop-blur">
                                <div className="hidden overflow-x-auto sm:block">
                                    <table className="min-w-full divide-y divide-white/10">
                                        <thead className="bg-white/[0.03]">
                                            <tr>
                                                {columns.map((c) => (
                                                    <th key={c.key} className="whitespace-nowrap px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-neutral-300">
                                                        {columnDefs[c.key].header}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-white/10">
                                            {senhas.data.map((s) => (
                                                <tr key={s.id} className="hover:bg-white/5">
                                                    {columns.map((c) => (
                                                        <td key={c.key} className="whitespace-nowrap px-5 py-3 text-sm text-neutral-300">
                                                            {columnDefs[c.key].render(s)}
                                                        </td>
                                                    ))}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                {/* Mobile */}
                                <div className="divide-y divide-white/10 sm:hidden">
                                    {senhas.data.map((s) => (
                                        <div key={s.id} className="space-y-1 p-4">
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    {columnDefs.codigo.render(s)}
                                                    <p className="text-sm text-white">{s.nome || '-'}</p>
                                                </div>
                                                {columnDefs.status.render(s)}
                                            </div>
                                            <p className="text-sm text-neutral-400">{s.tipo_atendimento?.nome || '-'}</p>
                                            <p className="text-xs text-neutral-500">
                                                {formatDate(s.created_at)} · {s.guiche?.nome || 'Sem guichê'} · {formatTempo(s.tempo_atendimento)}
                                            </p>
                                        </div>
                                    ))}
                                </div>

                                {senhas.links?.length > 3 && (
                                    <div className="flex flex-col gap-3 border-t border-white/10 bg-white/[0.02] px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                                        <div className="text-sm text-neutral-400">
                                            Mostrando <span className="font-medium text-white">{senhas.from || 0}</span> até{' '}
                                            <span className="font-medium text-white">{senhas.to || 0}</span> de{' '}
                                            <span className="font-medium text-white">{senhas.total || 0}</span> resultados
                                        </div>
                                        <div className="flex flex-wrap gap-1">
                                            {senhas.links.map((link, idx) => {
                                                const isFirst = idx === 0;
                                                const isLast = idx === senhas.links.length - 1;
                                                const label = isFirst ? '← Anterior' : isLast ? 'Próximo →' : link.label;
                                                return (
                                                    <button
                                                        key={idx}
                                                        disabled={!link.url || link.active}
                                                        onClick={() => {
                                                            const page = new URL(link.url).searchParams.get('page') || 1;
                                                            submit({ page });
                                                        }}
                                                        className={`rounded-lg px-3 py-1.5 text-sm transition-all ${link.active
                                                            ? 'bg-blue-500 font-medium text-white'
                                                            : !link.url
                                                                ? 'cursor-not-allowed text-neutral-600'
                                                                : 'text-neutral-300 hover:bg-white/10 hover:text-white'
                                                            }`}
                                                        dangerouslySetInnerHTML={{ __html: label }}
                                                    />
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
