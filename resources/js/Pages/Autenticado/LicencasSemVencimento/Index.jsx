import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { MagnifyingGlassIcon, PlusIcon, PrinterIcon } from '@heroicons/react/24/outline';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { formatarCpf } from '@/Pages/Solicitacao/Utils/fieldHelpers';

const formatDate = (value) => value ? value.slice(0, 10).split('-').reverse().join('/') : '—';

function PdfLink({ licenca }) {
    return licenca.anexo ? (
        <a href={route('licenca-sem-vencimento.pdf', licenca.id)} target="_blank" rel="noopener noreferrer"
            className="inline-flex items-center gap-2 whitespace-nowrap rounded-xl bg-blue-500/10 px-3 py-2 text-sm text-blue-300 ring-1 ring-blue-400/20 hover:bg-blue-500/15"
            aria-label={`Abrir PDF da licença de ${licenca.nome} para imprimir`}>
            <PrinterIcon className="h-4 w-4" /> PDF / Imprimir
        </a>
    ) : <span className="text-sm text-neutral-500">PDF indisponível</span>;
}

export default function Index({ licencas, filtros }) {
    const { auth } = usePage().props;
    const [busca, setBusca] = useState(filtros.busca || '');
    const filtrar = (event) => {
        event.preventDefault();
        router.get(route('licenca-sem-vencimento.index'), { busca: busca.trim() || undefined }, {
            preserveState: true, replace: true,
        });
    };

    return (
        <AuthenticatedLayout>
            <Head title="Licenças Sem Vencimento" />
            <div className="min-h-screen bg-gradient-to-br from-neutral-800 via-neutral-900 to-black py-12">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <header className="mb-8 flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-white">Licenças Sem Vencimento</h1>
                            <p className="mt-1 max-w-xl text-sm text-neutral-300/80">Abra o PDF preenchido para imprimir e colher a assinatura do servidor à caneta.</p>
                        </div>
                        {auth.permissions.includes('criar-solicitacoes') && (
                            <Link href={route('licenca-sem-vencimento.create')}
                                className="inline-flex items-center gap-2 rounded-2xl bg-white/10 px-4 py-2 text-white shadow-lg ring-1 ring-white/15 backdrop-blur hover:bg-white/15 focus:outline-none focus:ring-2 focus:ring-white/30">
                                <PlusIcon className="h-5 w-5" /> Nova licença
                            </Link>
                        )}
                    </header>

                    <form onSubmit={filtrar} className="mb-6 flex flex-col gap-3 rounded-2xl bg-white/5 p-4 ring-1 ring-white/10 backdrop-blur sm:flex-row sm:items-end sm:p-5">
                        <div className="flex-1">
                            <label htmlFor="busca-licenca" className="mb-1 block text-sm font-medium text-neutral-300">Buscar licença</label>
                            <input id="busca-licenca" type="search" value={busca} maxLength={255} onChange={(event) => setBusca(event.target.value)}
                                placeholder="Nome, CPF ou matrícula"
                                className="w-full rounded-xl border border-white/10 bg-black/20 px-3 py-2 text-sm text-white placeholder:text-neutral-500 focus:border-cyan-400/60 focus:outline-none focus:ring-cyan-400/30" />
                        </div>
                        <button type="submit" className="inline-flex items-center justify-center gap-2 rounded-xl bg-white/10 px-4 py-2 text-sm font-medium text-white ring-1 ring-white/15 hover:bg-white/15">
                            <MagnifyingGlassIcon className="h-4 w-4" /> Buscar
                        </button>
                    </form>

                    {licencas.data.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-white/15 bg-white/5 p-10 text-center text-neutral-300 backdrop-blur">
                            Nenhuma licença encontrada.
                        </div>
                    ) : (
                        <section aria-label="Licenças cadastradas" className="overflow-hidden rounded-2xl border border-white/10 bg-white/5 shadow-2xl ring-1 ring-white/10 backdrop-blur">
                            <div className="hidden overflow-x-auto md:block">
                                <table className="min-w-full divide-y divide-white/10">
                                    <thead className="bg-white/[0.03]">
                                        <tr>{['Registro', 'Servidor', 'CPF', 'Matrícula', 'Período da licença', 'Criada em', 'PDF'].map((title) => (
                                            <th key={title} className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-neutral-300">{title}</th>
                                        ))}</tr>
                                    </thead>
                                    <tbody className="divide-y divide-white/10">
                                        {licencas.data.map((licenca) => (
                                            <tr key={licenca.id} className="hover:bg-white/5">
                                                <td className="px-4 py-4 font-mono text-sm text-neutral-300">#{licenca.id}</td>
                                                <td className="px-4 py-4 text-sm font-medium text-white">{licenca.nome}</td>
                                                <td className="whitespace-nowrap px-4 py-4 text-sm text-neutral-300">{formatarCpf(licenca.cpf)}</td>
                                                <td className="px-4 py-4 text-sm text-neutral-300">{licenca.matricula || '—'}</td>
                                                <td className="whitespace-nowrap px-4 py-4 text-sm text-neutral-300">{formatDate(licenca.dados_formulario?.inicio_licenca)} a {formatDate(licenca.dados_formulario?.termino_licenca)}</td>
                                                <td className="px-4 py-4 text-sm text-neutral-300">{formatDate(licenca.created_at)}</td>
                                                <td className="px-4 py-4"><PdfLink licenca={licenca} /></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <div className="divide-y divide-white/10 md:hidden">
                                {licencas.data.map((licenca) => (
                                    <div key={licenca.id} className="space-y-2 p-4">
                                        <div className="flex items-start justify-between gap-3">
                                            <h2 className="font-medium text-white">{licenca.nome}</h2>
                                            <span className="font-mono text-xs text-neutral-400">#{licenca.id}</span>
                                        </div>
                                        <p className="text-sm text-neutral-400">CPF: {formatarCpf(licenca.cpf)} · Matrícula: {licenca.matricula || '—'}</p>
                                        <p className="text-sm text-neutral-400">{formatDate(licenca.dados_formulario?.inicio_licenca)} a {formatDate(licenca.dados_formulario?.termino_licenca)}</p>
                                        <PdfLink licenca={licenca} />
                                    </div>
                                ))}
                            </div>
                            <div className="flex flex-col gap-3 border-t border-white/10 bg-white/[0.02] px-4 py-4 sm:flex-row sm:items-center sm:justify-between">
                                <p className="text-sm text-neutral-400">Mostrando {licencas.from} até {licencas.to} de {licencas.total} registros</p>
                                {licencas.last_page > 1 && (
                                    <div className="flex gap-2">
                                        {[['Anterior', licencas.prev_page_url], ['Próxima', licencas.next_page_url]].map(([label, url]) => (
                                            <button key={label} type="button" disabled={!url} onClick={() => router.get(url, {}, { preserveState: true })}
                                                className="rounded-lg px-3 py-1.5 text-sm text-neutral-300 hover:bg-white/10 disabled:cursor-not-allowed disabled:opacity-40">{label}</button>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </section>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
