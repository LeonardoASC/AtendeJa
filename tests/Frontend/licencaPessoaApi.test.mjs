import test from 'node:test';
import assert from 'node:assert/strict';
import {
    mapearPessoaLicenca,
    normalizarCpf,
    preencherPessoaLicenca,
    selecionarPessoaLicenca,
    trocarCpfLicenca,
} from '../../resources/js/Pages/Autenticado/LicencasSemVencimento/Utils/pessoaApi.js';

const cadastro = {
    CPF: '52998224725', NOME: ' Servidor de Teste ', MATRICULA: '00123', EMAIL: [' SERVIDOR@EXAMPLE.TEST '],
    DADOS_API: {
        CARGO_ATUAL: 'Analista', TEL_CELULAR: ' (38) 99999-9999 ', TEL_RESIDENCIAL: [],
        NOME_ORGAO_ORIGEM: 'Município', DEPENDENTES: [{ NOME: 'Dependente', EMAIL: 'dependente@example.test' }],
    },
};

const formulario = () => ({
    cpf: cadastro.CPF, nome: 'Nome revisado', matricula: '123', email: 'manual@example.test', telefone: '3833333333',
    dados_formulario: {
        cargo_efetivo: 'Cargo revisado', lotacao: 'Secretaria informada', whatsapp: '38988888888',
        inicio_licenca: '2026-12-01', base_contribuicao: '5000.00',
        documentos: { autorizacao_licenca: true, demonstrativo_remuneracao: false },
    },
});

test('preenche os dados principais usando a estrutura retornada pela rota existente', () => {
    assert.deepEqual(mapearPessoaLicenca(cadastro), {
        nome: 'Servidor de Teste', matricula: '00123', email: 'servidor@example.test', telefone: '38999999999',
        dados_formulario: { cargo_efetivo: 'Analista', lotacao: '', whatsapp: '' },
    });
});

test('tolera campos vazios, arrays e objetos da API legada sem copiar dados de dependentes', () => {
    assert.deepEqual(mapearPessoaLicenca({
        NOME: [], MATRICULA: null, EMAIL: {},
        DADOS_API: { NOME: [''], TEL_CELULAR: [], CARGO_ATUAL: {}, DEPENDENTES: cadastro.DADOS_API.DEPENDENTES },
    }), {
        nome: '', matricula: '', email: '', telefone: '',
        dados_formulario: { cargo_efetivo: '', lotacao: '', whatsapp: '' },
    });
});

test('aproveita campos disponíveis e um telefone alternativo válido quando o celular está incompleto', () => {
    const pessoa = mapearPessoaLicenca({ DADOS_API: {
        NOME: 'Servidor Teste', MATRICULA_FUNCIONAL: 12345, EMAIL: 'sem-email-valido',
        CARGO_EFETIVO: 'Técnico', CARGO_ATUAL: 'Analista', LOTACAO: 'Secretaria',
        WHATSAPP: ['(38) 98888-8888'], TEL_CELULAR: '9999', TEL_OUTRO: ['(38) 3333-3333'],
    } });
    assert.equal(pessoa.matricula, '12345');
    assert.equal(pessoa.email, '');
    assert.equal(pessoa.telefone, '3833333333');
    assert.deepEqual(pessoa.dados_formulario, { cargo_efetivo: 'Técnico', lotacao: 'Secretaria', whatsapp: '38988888888' });
});

test('seleciona o CPF consultado mesmo quando a resposta contém outros cadastros', () => {
    const outro = { ...cadastro, CPF: '11144477735' };
    const semCpf = { NOME: 'Cadastro sem CPF' };
    assert.equal(selecionarPessoaLicenca([outro, semCpf, cadastro], '529.982.247-25'), cadastro);
    assert.equal(selecionarPessoaLicenca([outro], '52998224725'), null);
});

test('trata respostas vazias ou malformadas sem preencher uma pessoa', () => {
    for (const resposta of [undefined, null, {}, [], [null, [], 'texto', {}]]) {
        assert.equal(selecionarPessoaLicenca(resposta, cadastro.CPF), null);
    }
});

test('a consulta preserva os campos manuais ausentes na API e os dados da licença', () => {
    const atuais = formulario();
    const copia = structuredClone(atuais);
    const preenchido = preencherPessoaLicenca(atuais, cadastro);
    assert.equal(preenchido.nome, 'Servidor de Teste');
    assert.equal(preenchido.dados_formulario.lotacao, 'Secretaria informada');
    assert.equal(preenchido.dados_formulario.whatsapp, '38988888888');
    assert.equal(preenchido.dados_formulario.inicio_licenca, '2026-12-01');
    assert.equal(preenchido.dados_formulario.base_contribuicao, '5000.00');
    assert.deepEqual(preenchido.dados_formulario.documentos, atuais.dados_formulario.documentos);
    assert.deepEqual(atuais, copia);
});

test('trocar o CPF remove os dados pessoais do servidor anterior', () => {
    const atuais = formulario();
    const novo = trocarCpfLicenca(atuais, '111.444.777-35');
    assert.equal(novo.cpf, '11144477735');
    for (const campo of ['nome', 'matricula', 'email', 'telefone']) assert.equal(novo[campo], '');
    for (const campo of ['cargo_efetivo', 'lotacao', 'whatsapp']) assert.equal(novo.dados_formulario[campo], '');
    assert.equal(novo.dados_formulario.inicio_licenca, atuais.dados_formulario.inicio_licenca);
    assert.equal(atuais.nome, 'Nome revisado');
});

test('normaliza CPF digitado ou colado mantendo no máximo onze dígitos', () => {
    assert.equal(normalizarCpf('529.982.247-25'), '52998224725');
    assert.equal(normalizarCpf('5299822472599'), '52998224725');
    assert.equal(normalizarCpf(null), '');
});
