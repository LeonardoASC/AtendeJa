export const normalizarCpf = (value = '') => String(value ?? '').replace(/\D/g, '').slice(0, 11);

export const formatarCpf = (value = '') => {
    const digits = normalizarCpf(value);
    if (digits.length <= 3) return digits;
    if (digits.length <= 6) return `${digits.slice(0, 3)}.${digits.slice(3)}`;
    if (digits.length <= 9) return `${digits.slice(0, 3)}.${digits.slice(3, 6)}.${digits.slice(6)}`;
    return `${digits.slice(0, 3)}.${digits.slice(3, 6)}.${digits.slice(6, 9)}-${digits.slice(9)}`;
};

const textoApi = (...values) => values.flat(Infinity)
    .filter((value) => typeof value === 'string' || typeof value === 'number')
    .map((value) => String(value).trim())
    .find((value) => value && value !== '[]') || '';

const telefoneApi = (...values) => values.flat(Infinity)
    .map((value) => textoApi(value).replace(/\D/g, ''))
    .find((value) => /^\d{10,11}$/.test(value)) || '';

export function mapearPessoaLicenca(pessoa = {}) {
    const dados = pessoa.DADOS_API && !Array.isArray(pessoa.DADOS_API) && typeof pessoa.DADOS_API === 'object'
        ? pessoa.DADOS_API : {};
    const email = textoApi(pessoa.EMAIL, dados.EMAIL).toLowerCase();

    return {
        nome: textoApi(pessoa.NOME, dados.NOME),
        matricula: textoApi(pessoa.MATRICULA, dados.MATRICULA, dados.MATRICULA_FUNCIONAL),
        email: /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) ? email : '',
        telefone: telefoneApi(dados.TEL_CELULAR, dados.TEL_RESIDENCIAL, dados.TEL_OUTRO),
        dados_formulario: {
            cargo_efetivo: textoApi(dados.CARGO_EFETIVO, dados.CARGO_ATUAL),
            lotacao: textoApi(dados.LOTACAO, dados.SECRETARIA),
            whatsapp: telefoneApi(dados.WHATSAPP),
        },
    };
}

export function selecionarPessoaLicenca(registros, cpf) {
    if (!Array.isArray(registros)) return null;

    const candidatos = registros.filter((pessoa) => {
        if (!pessoa || typeof pessoa !== 'object' || Array.isArray(pessoa)) return false;
        return Object.values(mapearPessoaLicenca(pessoa)).some((value) => typeof value === 'string' && value !== '');
    });
    const cpfPessoa = (pessoa) => normalizarCpf(pessoa.CPF || pessoa.DADOS_API?.CPF);

    return candidatos.find((pessoa) => cpfPessoa(pessoa) === normalizarCpf(cpf))
        || candidatos.find((pessoa) => !cpfPessoa(pessoa)) || null;
}

export function preencherPessoaLicenca(atuais, pessoa) {
    const { dados_formulario, ...principais } = mapearPessoaLicenca(pessoa);
    const preenchidos = (values) => Object.fromEntries(Object.entries(values).filter(([, value]) => value !== ''));

    return {
        ...atuais,
        ...preenchidos(principais),
        dados_formulario: { ...atuais.dados_formulario, ...preenchidos(dados_formulario) },
    };
}

export function trocarCpfLicenca(atuais, cpf) {
    return {
        ...atuais,
        cpf: normalizarCpf(cpf),
        nome: '', matricula: '', email: '', telefone: '',
        dados_formulario: {
            ...atuais.dados_formulario,
            cargo_efetivo: '', lotacao: '', whatsapp: '',
        },
    };
}
