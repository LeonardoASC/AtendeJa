import { useEffect, useRef, useState } from 'react';
import axios from 'axios';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ArrowLeftIcon, ArrowPathIcon, ChevronDownIcon, MagnifyingGlassIcon, PlusIcon } from '@heroicons/react/24/outline';
import { formatarCpf } from './Utils/fieldHelpers';
import { normalizarCpf, preencherPessoaLicenca, selecionarPessoaLicenca, trocarCpfLicenca } from './Utils/licencaPessoaApi';

const sections = [
    {
        title: 'Dados do servidor',
        fields: [
            ['nome', 'Nome', 'text', 255],
            ['matricula', 'Matrícula', 'text', 50],
            ['cargo_efetivo', 'Cargo efetivo', 'text', 150],
            ['lotacao', 'Secretaria/Unidade de lotação', 'text', 200],
            ['telefone', 'Telefone com DDD', 'tel', 20],
            ['email', 'E-mail', 'email', 255],
            ['whatsapp', 'WhatsApp com DDD', 'tel', 20, false],
        ],
    },
    {
        title: 'Dados da licença',
        fields: [
            ['ato_autorizativo', 'Ato administrativo autorizativo', 'text', 200],
            ['data_ato', 'Data do ato', 'date'],
            ['inicio_licenca', 'Início da licença', 'date'],
            ['termino_licenca', 'Término autorizado', 'date'],
        ],
    },
    {
        title: 'Informações contributivas',
        fields: [
            ['base_contribuicao', 'Base mensal de contribuição previdenciária (R$)', 'number'],
            ['aliquota', 'Alíquota da contribuição do servidor (%)', 'number'],
            ['valor_contribuicao', 'Valor mensal inicial da contribuição (R$)', 'number'],
            ['competencia_inicial', 'Competência inicial abrangida pela opção', 'month'],
        ],
    },
];

const administrativeFields = [
    ['data_formalizacao', 'Data da formalização da opção', 'date'],
    ['numero_protocolo', 'Número do protocolo', 'text', 80],
    ['competencia_registrada', 'Competência inicial registrada', 'month'],
    ['responsavel_atendimento', 'Responsável pelo atendimento – PREVMOC', 'text', 150],
    ['responsavel_registro', 'Responsável pelo registro – PREVMOC', 'text', 150],
];

const basicFields = ['nome', 'cpf', 'matricula', 'telefone', 'email'];

const inputClass = 'w-full rounded-xl border bg-black/20 px-3 py-2 text-sm text-white placeholder:text-neutral-500 focus:border-cyan-400/60 focus:outline-none focus:ring-cyan-400/30 [color-scheme:dark]';

function FieldError({ id, message }) {
    return message ? <p id={id} className="mt-1 text-sm text-rose-300">{message}</p> : null;
}

function FormSection({ id, title, children }) {
    return (
        <section aria-labelledby={id} className="rounded-2xl bg-white/5 p-4 ring-1 ring-white/10 backdrop-blur sm:p-5">
            <h2 id={id} className="mb-4 text-sm font-semibold uppercase tracking-wide text-neutral-200">{title}</h2>
            {children}
        </section>
    );
}

export default function LicencaSemVencimento({ termo, rascunho }) {
    const draft = rascunho?.dados_formulario || {};
    const [consulta, setConsulta] = useState('idle');
    const [tentativaConsulta, setTentativaConsulta] = useState(0);
    const preservarRascunho = useRef(Boolean(rascunho?.cpf));
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        ...Object.fromEntries(basicFields.map((field) => [field, rascunho?.[field] || ''])),
        dados_formulario: {
            ...Object.fromEntries([
                ...sections.flatMap((section) => section.fields),
                ...administrativeFields,
                ['observacoes'],
            ].filter(([field]) => !basicFields.includes(field)).map(([field]) => [field, draft[field] ?? ''])),
            documentos: {
                autorizacao_licenca: draft.documentos?.autorizacao_licenca ?? false,
                demonstrativo_remuneracao: draft.documentos?.demonstrativo_remuneracao ?? false,
            },
        },
    });

    const cpf = normalizarCpf(data.cpf);
    const buscando = consulta === 'loading';

    useEffect(() => {
        // Preserva os dados de um rascunho já revisado pelo atendente.
        if (preservarRascunho.current) {
            preservarRascunho.current = false;
            return;
        }
        if (cpf.length !== 11) {
            setConsulta('idle');
            return;
        }

        const controller = new AbortController();
        setConsulta('loading');
        const timeout = setTimeout(async () => {
            try {
                const { data: json } = await axios.get(route('busca.cpf.search'), {
                    params: { CPF: cpf },
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                    timeout: 25000,
                });
                if (controller.signal.aborted) return;
                if (json?.error) {
                    setConsulta('error');
                    return;
                }

                const pessoa = selecionarPessoaLicenca(json?.data, cpf);
                if (!pessoa) {
                    setConsulta('empty');
                    return;
                }

                setData((atuais) => normalizarCpf(atuais.cpf) === cpf ? preencherPessoaLicenca(atuais, pessoa) : atuais);
                setConsulta('success');
            } catch (error) {
                if (!controller.signal.aborted && !axios.isCancel(error)) setConsulta('error');
            }
        }, 300);

        return () => {
            clearTimeout(timeout);
            controller.abort();
        };
    }, [cpf, tentativaConsulta]);

    const trocarCpf = (value) => {
        const novoCpf = normalizarCpf(value);
        if (novoCpf === cpf) return;
        setConsulta('idle');
        clearErrors('cpf', 'nome', 'matricula', 'email', 'telefone', 'dados_formulario.cargo_efetivo', 'dados_formulario.lotacao', 'dados_formulario.whatsapp');
        setData((atuais) => trocarCpfLicenca(atuais, novoCpf));
    };

    const updateTerm = (field, value) => {
        setData('dados_formulario', { ...data.dados_formulario, [field]: value });
    };

    const renderField = ([field, label, type = 'text', maxLength, required = true]) => {
        const basic = basicFields.includes(field);
        const key = basic ? field : `dados_formulario.${field}`;
        const errorId = `${field}-error`;

        return (
            <div key={field}>
                <label htmlFor={field} className="mb-1 block text-sm font-medium text-neutral-300">{label}{required ? ' *' : ''}</label>
                <input
                    id={field}
                    name={key}
                    type={type}
                    className={`${inputClass} ${errors[key] ? 'border-rose-400/60' : 'border-white/10'}`}
                    value={basic ? data[field] : data.dados_formulario[field]}
                    onChange={(event) => basic ? setData(field, event.target.value) : updateTerm(field, event.target.value)}
                    required={required}
                    disabled={buscando && (basic || ['cargo_efetivo', 'lotacao', 'whatsapp'].includes(field))}
                    maxLength={maxLength}
                    inputMode={field === 'cpf' ? 'numeric' : type === 'number' ? 'decimal' : undefined}
                    min={type === 'number' ? '0.01' : field === 'termino_licenca' ? data.dados_formulario.inicio_licenca || undefined : undefined}
                    max={type === 'number' ? (field === 'aliquota' ? '100' : '99999999.99') : undefined}
                    step={type === 'number' ? '0.01' : undefined}
                    aria-invalid={Boolean(errors[key])}
                    aria-describedby={errors[key] ? errorId : undefined}
                />
                <FieldError id={errorId} message={errors[key]} />
            </div>
        );
    };

    const submit = (event) => {
        event.preventDefault();
        if (buscando) return;
        post(route('licenca-sem-vencimento.store'), {
            onError: () => requestAnimationFrame(() => document.querySelector('[aria-invalid="true"]')?.focus()),
        });
    };

    return (
        <AuthenticatedLayout>
            <Head title="Licença Sem Vencimento" />
            <div className="min-h-screen bg-gradient-to-br from-neutral-800 via-neutral-900 to-black py-12">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <header className="mb-8">
                        <Link href={route('licenca-sem-vencimento.index')} className="mb-4 inline-flex items-center gap-1 text-sm text-neutral-300 hover:text-white">
                            <ArrowLeftIcon className="h-4 w-4" /> Voltar para a lista
                        </Link>
                        <h1 className="text-2xl font-bold tracking-tight text-white">Licença Sem Vencimento</h1>
                        <p className="mt-1 max-w-2xl text-sm text-neutral-300/80">Preencha os dados para gerar o termo, imprimir e colher a assinatura do servidor à caneta.</p>
                        <p className="mt-2 text-xs text-neutral-400">Campos com * são obrigatórios.</p>
                    </header>

                <form onSubmit={submit} className="space-y-6">
                    <FormSection id="licenca-consulta-cpf" title="Consultar servidor pelo CPF">
                        <p id="cpf-help" className="mb-4 text-sm text-neutral-400">Digite o CPF para buscar os dados do cadastro. Confira as informações retornadas e complete o que faltar.</p>
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
                            <div className="w-full sm:max-w-sm">
                                <label htmlFor="cpf" className="mb-1 block text-sm font-medium text-neutral-300">CPF *</label>
                                <input id="cpf" name="cpf" type="text" inputMode="numeric" autoComplete="off" autoFocus
                                    className={`${inputClass} text-lg tracking-wide ${errors.cpf ? 'border-rose-400/60' : 'border-cyan-400/40'}`}
                                    placeholder="000.000.000-00" maxLength={14} required
                                    value={formatarCpf(cpf)} onChange={(event) => trocarCpf(event.target.value)}
                                    disabled={processing}
                                    aria-invalid={Boolean(errors.cpf)}
                                    aria-describedby={`cpf-help cpf-consulta-status${errors.cpf ? ' cpf-error' : ''}`} />
                            </div>
                            <button type="button" onClick={() => setTentativaConsulta((atual) => atual + 1)}
                                disabled={cpf.length !== 11 || buscando || processing}
                                className="inline-flex items-center justify-center gap-2 rounded-xl bg-white/10 px-4 py-2.5 text-sm font-medium text-white ring-1 ring-white/15 hover:bg-white/15 disabled:cursor-not-allowed disabled:opacity-60">
                                {buscando ? <ArrowPathIcon className="h-4 w-4 animate-spin" /> : <MagnifyingGlassIcon className="h-4 w-4" />}
                                {buscando ? 'Consultando…' : 'Consultar CPF'}
                            </button>
                        </div>
                        <FieldError id="cpf-error" message={errors.cpf} />
                        <div id="cpf-consulta-status" role="status" aria-live="polite" className="mt-3 text-sm">
                            {buscando && <p className="text-cyan-300">Consultando os dados do servidor…</p>}
                            {consulta === 'success' && <p className="text-emerald-300">Dados encontrados e preenchidos. Confira as informações e complete os campos restantes.</p>}
                            {consulta === 'empty' && <p className="text-amber-300">CPF não encontrado no cadastro. Confira o número ou preencha os dados manualmente.</p>}
                            {consulta === 'error' && <p className="text-amber-300">Não foi possível consultar o CPF. Tente novamente ou preencha os dados manualmente.</p>}
                        </div>
                    </FormSection>
                    {sections.map((section, index) => (
                        <FormSection key={section.title} id={`licenca-secao-${index}`} title={section.title}>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">{section.fields.map(renderField)}</div>
                            {index === 2 && <p className="mt-4 text-sm text-neutral-400">{termo.informacoes}</p>}
                        </FormSection>
                    ))}

                    <FormSection id="licenca-termo" title="Termo para assinatura">
                        <p className="mb-4 text-sm text-neutral-400">As declarações abaixo constarão no PDF e serão assinadas pelo servidor no documento impresso.</p>
                        <details className="group rounded-xl border border-white/10 bg-black/10">
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm font-medium text-neutral-200 hover:bg-white/5 [&::-webkit-details-marker]:hidden">
                                Ler as condições e responsabilidades do termo
                                <ChevronDownIcon className="h-4 w-4 shrink-0 transition-transform group-open:rotate-180" />
                            </summary>
                            <div className="space-y-4 border-t border-white/10 p-4 text-sm leading-relaxed text-neutral-300">
                                <p>{termo.opcao}</p>
                                <p className="font-medium text-neutral-200">Declaro estar ciente de que:</p>
                                <div className="space-y-3">{termo.declaracoes.map((text) => <p key={text}>{text}</p>)}</div>
                                <p>{termo.ciencia}</p>
                            </div>
                        </details>
                    </FormSection>

                    <FormSection id="licenca-registro" title="Registro administrativo">
                        <p className="mb-4 text-sm text-neutral-400">Preenchimento pelo atendimento. Os campos ainda não informados ficarão em branco no documento.</p>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {administrativeFields.map(([field, label, type, maxLength]) => renderField([field, label, type, maxLength, false]))}
                            <div className="sm:col-span-2 lg:col-span-3">
                                <label htmlFor="observacoes" className="mb-1 block text-sm font-medium text-neutral-300">Observações</label>
                                <textarea id="observacoes" name="dados_formulario.observacoes" rows={3} maxLength={1000}
                                    className={`${inputClass} ${errors['dados_formulario.observacoes'] ? 'border-rose-400/60' : 'border-white/10'}`}
                                    aria-invalid={Boolean(errors['dados_formulario.observacoes'])}
                                    aria-describedby={errors['dados_formulario.observacoes'] ? 'observacoes-error' : undefined}
                                    value={data.dados_formulario.observacoes} onChange={(event) => updateTerm('observacoes', event.target.value)} />
                                <FieldError id="observacoes-error" message={errors['dados_formulario.observacoes']} />
                            </div>
                        </div>
                        <h3 className="mb-3 mt-5 text-sm font-semibold text-neutral-200">Documentos apresentados</h3>
                        <div className="space-y-3">
                            {Object.entries(termo.documentos).map(([key, label]) => (
                                <div key={key}>
                                    <label className="flex items-start gap-3 text-sm text-neutral-300">
                                        <input type="checkbox" name={`dados_formulario.documentos.${key}`}
                                            className="mt-0.5 h-4 w-4 rounded border-white/20 bg-black/20 text-cyan-600 focus:ring-cyan-400/30"
                                            checked={data.dados_formulario.documentos[key]}
                                            onChange={(event) => updateTerm('documentos', { ...data.dados_formulario.documentos, [key]: event.target.checked })} />
                                        <span>{label}</span>
                                    </label>
                                    <FieldError message={errors[`dados_formulario.documentos.${key}`]} />
                                </div>
                            ))}
                        </div>
                    </FormSection>

                    <FieldError message={errors.dados_formulario || errors.error} />
                    {Object.keys(errors).length > 0 && <p role="alert" className="text-sm text-rose-300">Revise os campos indicados antes de continuar.</p>}
                    <div className="flex flex-col gap-4 border-t border-white/10 pt-5 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-sm text-neutral-400">Após criar a licença, abra o PDF na lista para imprimir e colher a assinatura.</p>
                        <button type="submit" disabled={processing || buscando}
                            className="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-white/10 px-4 py-2 text-sm font-medium text-white ring-1 ring-white/15 backdrop-blur hover:bg-white/15 focus:outline-none focus:ring-2 focus:ring-white/30 disabled:cursor-not-allowed disabled:opacity-60">
                            {processing ? 'Criando licença…' : 'Criar licença'}
                            {!processing && <PlusIcon className="h-4 w-4" />}
                        </button>
                    </div>
                </form>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
