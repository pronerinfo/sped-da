<?php

namespace NFePHP\DA\NFe;

/**
 * DANFE do leiaute da Reforma Tributária do Consumo (NT 2026.010), retrato.
 *
 * Reaproveita canhoto, chave, destinatário, fatura e transporte da Danfe.
 * Redesenha o cabeçalho fiscal, os totais e a grade de itens para IBS, CBS e IS.
 * Tag ausente fica em branco: nenhum valor é inventado.
 */
class DanfeRtc extends Danfe
{
    /**
     * @param string $xml
     */
    public function __construct($xml)
    {
        parent::__construct($xml);
        $this->hCabecalho = 54;
        $this->hCabecalhoItens = 12;
        $this->hImposto = empty($this->dom) ? 18 : $this->alturaImpostoRtc();
    }

    /**
     * @return DanfeRtcPdf
     */
    protected function novoPdf()
    {
        return new DanfeRtcPdf($this->orientacao, 'mm', $this->papel);
    }

    /**
     * Inclui CRT e reserva o quadro de regime de apuração do IBS/CBS.
     *
     * @param float $x
     * @param float $y
     * @param string $pag
     * @param string $totPag
     * @return float
     */
    protected function header($x = 0, $y = 0, $pag = '1', $totPag = '1')
    {
        $y = parent::header($x, $y, $pag, $totPag);
        $maxW = $this->larguraUtil($pag);
        $h = 7;
        // Mesma grade da linha de IE/IM logo acima: coluna de 25% e valor centralizado.
        $wCrt = round($maxW * 0.250, 0);
        $crt = $this->getTagValue($this->emit, 'CRT');
        $this->caixa($x, $y, $wCrt, $h, 'CÓDIGO DE REGIME TRIBUTÁRIO', $this->rotuloCrt($crt), 10, 'C');
        $this->caixa(
            $x + $wCrt,
            $y,
            $maxW - $wCrt,
            $h,
            'TIPO DE REGIME DE APURAÇÃO DO IBS E DA CBS',
            '',
            10,
            'C'
        );

        return $y + $h;
    }

    /**
     * Totais em três blocos: produtos/nota, ICMS/IPI e IBS/CBS/IS.
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function imposto($x, $y)
    {
        $w = $this->larguraUtil(1);
        $y = $this->tituloBloco($x, $y, $w, 'TOTAL DOS PRODUTOS E DA NOTA');
        $y = $this->linhaTotais($x, $y, $w, [
            ['PRODUTOS', $this->textoNumero($this->ICMSTot, 'vProd')],
            ['FRETE', $this->textoNumero($this->ICMSTot, 'vFrete')],
            ['SEGURO', $this->textoNumero($this->ICMSTot, 'vSeg')],
            ['DESCONTO', $this->textoNumero($this->ICMSTot, 'vDesc')],
            ['OUTRAS DESPESAS', $this->textoNumero($this->ICMSTot, 'vOutro')],
            ['TOTAL DA NOTA', $this->textoNumero($this->ICMSTot, 'vNF')],
        ]);

        $y = $this->tituloBloco($x, $y, $w, 'TOTAL DO ICMS / IPI');
        $y = $this->linhaTotais($x, $y, $w, [
            ['BASE DE CÁLC. DO ICMS', $this->textoNumero($this->ICMSTot, 'vBC')],
            ['VALOR DO ICMS', $this->textoNumero($this->ICMSTot, 'vICMS')],
            ['BASE DE CÁLC. ICMS ST', $this->textoNumero($this->ICMSTot, 'vBCST')],
            ['VALOR DO ICMS ST', $this->textoNumero($this->ICMSTot, 'vST')],
            ['VALOR TOTAL IPI', $this->textoNumero($this->ICMSTot, 'vIPI')],
        ]);
        $opcionais = $this->camposIcmsOpcionais();
        foreach (array_chunk($opcionais, 4) as $linha) {
            $y = $this->linhaTotais($x, $y, $w, $linha);
        }

        $ibs = $this->dom->getElementsByTagName('IBSCBSTot')->item(0);
        $isTot = $this->dom->getElementsByTagName('ISTot')->item(0);
        $y = $this->tituloBloco($x, $y, $w, 'TOTAL DO IBS / CBS / IS');
        $y = $this->linhaTotais($x, $y, $w, [
            ['VALOR DA CBS', $this->textoNumero($ibs, 'vCBS')],
            ['VALOR DO IBS UF', $this->textoNumero($ibs, 'vIBSUF')],
            ['VALOR DO IBS MUNICÍPIO', $this->textoNumero($ibs, 'vIBSMun')],
            ['VALOR DO IMPOSTO SELETIVO', $this->textoNumero($isTot, 'vIS')],
        ]);
        $mono = $this->camposMonoOpcionais();
        if (!empty($mono)) {
            $y = $this->linhaTotais($x, $y, $w, $mono);
        }

        return $y;
    }

    /**
     * O ISSQN vem logo após os totais, antes do transportador, como nos modelos da NT 2026.010
     * (retrato e paisagem), na largura útil da folha.
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function transporte($x, $y)
    {
        if ($this->temIssqn()) {
            $w = $this->larguraUtil(1);
            $y = $this->tituloBloco($x, $y, $w, 'CÁLCULO DO ISSQN');
            $y = $this->linhaTotais($x, $y, $w, [
                ['INSCRIÇÃO MUNICIPAL', $this->getTagValue($this->emit, 'IM')],
                ['VALOR TOTAL DOS SERVIÇOS', $this->textoNumero($this->ISSQNtot, 'vServ')],
                ['BASE DE CÁLCULO DO ISSQN', $this->textoNumero($this->ISSQNtot, 'vBC')],
                ['VALOR DO ISSQN', $this->textoNumero($this->ISSQNtot, 'vISS')],
            ]) + 1;
        }

        return parent::transporte($x, $y);
    }

    /**
     * Já impresso antes do transportador (transporte).
     *
     * @param float $x
     * @param float $y
     * @return float
     */
    protected function issqn($x, $y)
    {
        return $y;
    }

    /**
     * @return bool
     */
    protected function temIssqn()
    {
        return isset($this->ISSQNtot) && $this->getTagValue($this->ISSQNtot, 'vServ') > 0;
    }

    /**
     * Grade em faixa: identificação do item e, abaixo, base, alíquota e valor.
     *
     * @param float $x
     * @param float $y
     * @param int $nInicio
     * @param float $hmax
     * @param int $pag
     * @param int $totpag
     * @param float $hCabecItens
     * @return float
     */
    protected function itens($x, $y, &$nInicio, $hmax, $pag = 0, $totpag = 0, $hCabecItens = 7)
    {
        $this->medirFolha1($y, $hmax, $pag);
        $proximo = $this->det->item($nInicio);
        if ($proximo !== null && $hmax < $hCabecItens + $this->calculeHeight($proximo)) {
            // Nem um item cabe (paisagem com todos os quadros): a grade começa na folha seguinte,
            // em vez de uma grade sem altura sob os quadros de baixo.
            return $y;
        }
        $oldX = $x;
        $oldY = $y;
        $w = $this->larguraUtil($pag);
        $aFont = ['font' => $this->fontePadrao, 'size' => 7, 'style' => 'B'];
        $this->pdf->textBox($x, $y, $w, 4, 'DADOS DOS PRODUTOS / SERVIÇOS', $aFont, 'T', 'L', 0, '');
        $y += 3;
        $hmax += 1;
        $this->pdf->textBox($x, $y, $w, $hmax);
        $this->cabecalhoItens($x, $y, $w);
        $y += 8;

        $totItens = $this->det->length;
        $i = 0;
        $hUsado = $hCabecItens;
        foreach ($this->det as $det) {
            if ($i >= $nInicio) {
                $h = $this->calculeHeight($det, false);
                $hUsado += $h;
                if (($hmax - $hUsado) < 1 && $i < $totItens) {
                    if ($pag == $totpag) {
                        $totpag++;
                    }
                    $nInicio = $i;
                    break;
                }
                $this->faixaItem($oldX, $y, $w, $h, $det);
                $y += $h;
                $this->qtdeItensProc++;
            }
            $i++;
        }

        return $oldY + $hmax;
    }

    /**
     * @param \DOMElement $item
     * @param bool $mostrarUnidadeTributavel
     * @return float
     */
    protected function calculeHeight($item, $mostrarUnidadeTributavel = false)
    {
        return $this->medidaFaixa($item)['h'];
    }

    /**
     * @return int
     */
    protected function alturaImpostoRtc()
    {
        $linhasOpcionais = (int) ceil(count($this->camposIcmsOpcionais()) / 4);
        $h = (3 + 7) * 3;
        $h += $linhasOpcionais * 7;
        if (!empty($this->camposMonoOpcionais())) {
            $h += 7;
        }

        return $h + 1;
    }

    /**
     * Campos condicionados do bloco ICMS/IPI (NT 2026.010, item 4.4): só com valor no XML.
     * A lib grava esses totais zerados mesmo sem a operação, então zero não conta.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    protected function camposIcmsOpcionais()
    {
        $campos = [];
        $mapa = [
            'vFCP' => ['VALOR DO FCP', false],
            'vFCPST' => ['VALOR DO FCP RETIDO POR ST', false],
            'vICMSUFDest' => ['VALOR DO DIFAL NA UF DE DESTINO', false],
            'vFCPUFDest' => ['VALOR DO FCP NA UF DE DESTINO', false],
            'qBCMono' => ['BC DO ICMS MONOFÁSICO', true],
            'vICMSMono' => ['VALOR DO ICMS MONOFÁSICO', false],
            'qBCMonoReten' => ['BC DO ICMS MONOFÁSICO POR RETENÇÃO', true],
            'vICMSMonoReten' => ['VALOR DO ICMS MONOFÁSICO POR RETENÇÃO', false],
        ];
        foreach ($mapa as $tag => $def) {
            if ($this->valorPositivo($this->ICMSTot, $tag)) {
                $campos[] = [$def[0], $def[1]
                    ? $this->textoQuantidade($this->ICMSTot, $tag)
                    : $this->textoNumero($this->ICMSTot, $tag)];
            }
        }

        return $campos;
    }

    /**
     * Monofasia do bloco IBS/CBS/IS (NT 2026.010, itens 4.1 e 4.4): o par normal com o
     * grupo gMono, o par por retenção quando houver retenção. A lib grava gMono zerado
     * em toda nota, então o grupo só conta com algum valor.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    protected function camposMonoOpcionais()
    {
        if (empty($this->dom)) {
            return [];
        }
        $tot = $this->dom->getElementsByTagName('IBSCBSTot')->item(0);
        $gMono = $this->primeiroFilho($tot, 'gMono');
        $campos = [];
        $pares = [
            [['vIBSMono', 'VALOR DO IBS MONOFÁSICO'], ['vCBSMono', 'VALOR DA CBS MONOFÁSICA']],
            [
                ['vIBSMonoReten', 'VALOR DO IBS MONOFÁSICO POR RETENÇÃO'],
                ['vCBSMonoReten', 'VALOR DA CBS MONOFÁSICA POR RETENÇÃO'],
            ],
        ];
        foreach ($pares as $par) {
            if (!$this->valorPositivo($gMono, $par[0][0]) && !$this->valorPositivo($gMono, $par[1][0])) {
                continue;
            }
            foreach ($par as $campo) {
                $campos[] = [$campo[1], $this->textoNumero($gMono, $campo[0])];
            }
        }

        return $campos;
    }

    /**
     * @param \DOMNode|null $node
     * @param string $tag
     * @return bool
     */
    protected function valorPositivo($node, $tag)
    {
        $campo = $this->primeiroFilho($node, $tag);

        return !empty($campo) && (float) $campo->nodeValue > 0;
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $w
     * @param string $texto
     * @return float
     */
    protected function tituloBloco($x, $y, $w, $texto)
    {
        $aFont = ['font' => $this->fontePadrao, 'size' => 7, 'style' => 'B'];
        $this->pdf->textBox($x, $y, $w, 4, $texto, $aFont, 'T', 'L', 0, '');

        return $y + 3;
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $w
     * @param array<int, array{0: string, 1: string}> $campos
     * @return float
     */
    protected function linhaTotais($x, $y, $w, array $campos)
    {
        $n = max(1, count($campos));
        $largura = $w / $n;
        $h = 7;
        $cursor = $x;
        foreach ($campos as $campo) {
            $this->caixa($cursor, $y, $largura, $h, $campo[0], $campo[1], 10);
            $cursor += $largura;
        }

        return $y + $h;
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param string $titulo
     * @param string $valor
     * @param int $tamanhoValor
     * @param string $alinhamento L, C ou R, como no textBox
     * @return void
     */
    protected function caixa($x, $y, $w, $h, $titulo, $valor, $tamanhoValor, $alinhamento = 'R')
    {
        // Mesmo desenho dos quadros herdados da Danfe.
        $fontTitulo = ['font' => $this->fontePadrao, 'size' => 6, 'style' => ''];
        $fontValor = ['font' => $this->fontePadrao, 'size' => $tamanhoValor, 'style' => 'B'];
        $this->pdf->textBox($x, $y, $w, $h, $titulo, $fontTitulo, 'T', 'L', 1, '');
        $this->pdf->textBox($x, $y, $w, $h, $valor, $fontValor, 'B', $alinhamento, 0, '');
    }

    /**
     * @param float $x
     * @param float $y
     * @param float $w
     * @return void
     */
    protected function cabecalhoItens($x, $y, $w)
    {
        $cols = $this->colunasItem($w);
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => 'B'];
        $h = 8;
        $labels = [
            "DESCRIÇÃO DO PRODUTO / SERVIÇO",
            "CST / CFOP",
            "QTD / UN",
            "VLR UNIT",
            "VLR TOTAL",
            "BASES DE CÁLCULO",
            "ALÍQUOTAS",
            "VALOR DOS TRIBUTOS",
        ];
        foreach ($cols as $i => $largura) {
            $this->pdf->textBox($x, $y, $largura, $h, $labels[$i], $aFont, 'C', 'C', 1, '', false);
            $x += $largura;
        }
    }

    /**
     * Uma faixa por item: identificação à esquerda e quatro linhas de tributo à direita.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param \DOMElement $det
     * @return void
     */
    protected function faixaItem($x, $y, $w, $h, $det)
    {
        $medida = $this->medidaFaixa($det);
        $cols = $this->colunasItem($w);
        $lh = $medida['lh'];
        $hMiolo = $medida['hMiolo'];
        $prod = $det->getElementsByTagName('prod')->item(0);
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => ''];

        // grade cheia, como no modelo: colunas até o fim da faixa e linha entre os itens
        $cursor = $x;
        foreach ($cols as $i => $largura) {
            if ($i > 0) {
                $this->pdf->line($cursor, $y, $cursor, $y + $h);
            }
            $cursor += $largura;
        }

        $this->pdf->textBox($x, $y, $cols[0], $medida['hNome'], $medida['nome'], $aFont, 'T', 'L', 0, '', false);
        if ($medida['info'] !== '') {
            // false: quebra em linhas mantendo a fonte; o padrão (true) encolhe a fonte até caber numa linha.
            $this->pdf->textBox(
                $x,
                $y + $medida['hNome'],
                $cols[0],
                $medida['hInfo'],
                $medida['info'],
                $aFont,
                'T',
                'L',
                0,
                '',
                false
            );
        }
        // NCM e cClassTrib na base da descrição, à direita
        $this->pdf->textBox($x, $y + $hMiolo - $lh, $cols[0], $lh, $medida['rodape'], $aFont, 'B', 'R', 0, '');

        // CST e CFOP: rótulo, pontilhado e valor
        $xCst = $x + $cols[0];
        $linhaCst = 0;
        foreach ([['CST', $this->cstItem($det)], ['CFOP', $this->getTagValue($prod, 'CFOP')]] as $campo) {
            if ($campo[1] === '') {
                continue;
            }
            $this->pdf->textoRotulado($xCst, $y + ($linhaCst * $lh), $cols[1], $lh, $campo[0], $campo[1], $aFont);
            $linhaCst++;
        }

        $xQtd = $xCst + $cols[1];
        $un = $this->getTagValue($prod, 'uCom');
        $this->pdf->textBox($xQtd, $y, $cols[2], $lh, $this->textoQuantidade($prod, 'qCom'), $aFont, 'T', 'C', 0, '');
        $this->pdf->textBox($xQtd, $y + $lh, $cols[2], $lh, $un === '' ? '' : '[' . $un . ']', $aFont, 'T', 'C', 0, '');

        $xUnit = $xQtd + $cols[2];
        $vUnit = $this->textoValorUnitario($prod, 'vUnCom');
        $this->pdf->textBox($xUnit, $y, $cols[3], $lh, $vUnit, $aFont, 'T', 'R', 0, '');
        $xTotal = $xUnit + $cols[3];
        $this->pdf->textBox($xTotal, $y, $cols[4], $lh, $this->textoNumero($prod, 'vProd'), $aFont, 'T', 'R', 0, '');

        // bases, alíquotas e valores: "RÓTULO.....valor"; nos pares, a barra fica na mesma posição em todas as linhas
        $xColuna = $xTotal + $cols[4];
        foreach (['bases' => 5, 'aliquotas' => 6, 'valores' => 7] as $nome => $c) {
            $grade = $medida['tributos'][$nome];
            $wEsq = $grade['wEsq'];
            $wDir = $cols[$c] - $wEsq - $grade['sep'];
            foreach ($grade['linhas'] as $i => $linha) {
                $yLinha = $y + ($i * $lh);
                $esq = $linha['esq'];
                $dir = $linha['dir'];
                if (!$linha['par']) {
                    $this->pdf->textoRotulado($xColuna, $yLinha, $cols[$c], $lh, $esq[0], $esq[1], $aFont);
                    continue;
                }
                if ($esq !== null) {
                    $this->pdf->textoRotulado($xColuna, $yLinha, $wEsq, $lh, $esq[0], $esq[1], $aFont);
                }
                if ($dir !== null) {
                    $xDir = $xColuna + $wEsq + $grade['sep'];
                    $this->pdf->textoRotulado($xDir, $yLinha, $wDir, $lh, $dir[0], $dir[1], $aFont);
                }
                if ($linha['esq'] !== null && $linha['dir'] !== null) {
                    $this->pdf->textoSimples($xColuna + $wEsq, $yLinha, $grade['sep'], $lh, '/', $aFont, 'C');
                }
            }
            $xColuna += $cols[$c];
        }

        $this->pdf->line($x, $y + $h, $x + $w, $y + $h);
    }

    /**
     * Altura da faixa desenhada por faixaItem().
     *
     * @param \DOMElement $det
     * @return array<string, mixed> h, hMiolo, lh, hNome, hInfo, nome, info, rodape e tributos (grade)
     */
    protected function medidaFaixa($det)
    {
        $cols = $this->colunasItem($this->larguraUtil(1));
        $wDesc = max(10, $cols[0] - 1);
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => ''];
        $lh = 3.3;
        list($nome, $info) = $this->textoItem($det);
        // O textBox sem $force avança uma linha por tamanho da fonte (fontSize, em mm): as alturas
        // saem da fonte usada, não de um valor fixo. A 1ª linha do nome ocupa a linha da grade ($lh).
        $nNome = max(1, (int) $this->pdf->getNumLines($nome, $wDesc, $aFont));
        $hNome = $lh + ($nNome - 1) * $this->pdf->fontSize;
        $nInfo = $info === '' ? 0 : max(1, (int) $this->pdf->getNumLines($info, $wDesc, $aFont));
        $hInfo = $nInfo * $this->pdf->fontSize;
        $tributos = $this->gradeTributosItem($det);
        $hTexto = $hNome + $hInfo;
        // NCM e cClassTrib não colam na última linha do texto: a mesma folga que separa a descrição
        // das informações. Só com a descrição numa linha (que já ocupa a linha da grade) não há folga.
        $folgaNcm = ($nNome > 1 || $nInfo > 0) ? max(0, $lh - $this->pdf->fontSize) : 0;
        $hNcm = $lh + $folgaNcm;
        // Só as linhas que existem no XML: item sem tributo fica com a altura da descrição.
        $hTax = max(
            2,
            count($tributos['bases']['linhas']),
            count($tributos['aliquotas']['linhas']),
            count($tributos['valores']['linhas'])
        ) * $lh;
        $hMiolo = max($hTexto + $hNcm, $hTax);

        return [
            'h' => round($hMiolo + 1.2, 2),
            'hMiolo' => $hMiolo,
            'lh' => $lh,
            'hNome' => $hNome,
            'hInfo' => $hInfo,
            'nome' => $nome,
            'info' => $info,
            'rodape' => $this->rodapeItem($det),
            'tributos' => $tributos,
        ];
    }

    /**
     * Descrição do item, com as mesmas regras do DANFE clássico (descricaoProduto): xProd,
     * informações adicionais do item, complemento (lote, ICMS ST, FCI) quando descProdInfoComplemento
     * e item do pedido quando exibirNumeroItemPedido. O ";" vira quebra de linha (descProdQuebraLinha),
     * então informações separadas por ";" saem uma embaixo da outra, e o complemento começa em
     * linha própria, depois da última informação.
     *
     * @param \DOMElement $det
     * @return array{0: string, 1: string} 1ª linha (código + descrição) e as demais linhas
     */
    protected function textoItem($det)
    {
        $prod = $det->getElementsByTagName('prod')->item(0);
        if (empty($prod)) {
            return ['', ''];
        }
        // O clássico emenda o complemento (lote, ICMS ST, FCI) na última informação do item. Aqui ele
        // começa em linha própria: a descrição é montada sem e com o complemento, e a diferença é ele.
        $comComplemento = $this->descProdInfoComplemento;
        $comItemPedido = $this->exibirNumeroItemPedido;
        $this->descProdInfoComplemento = false;
        $this->exibirNumeroItemPedido = false;
        $base = (string) $this->descricaoProduto($det);
        $this->descProdInfoComplemento = $comComplemento;
        $completo = $comComplemento ? (string) $this->descricaoProduto($det) : $base;
        $this->exibirNumeroItemPedido = $comItemPedido;
        $complemento = '';
        if ($completo !== $base && strpos($completo, $base) === 0) {
            $complemento = substr($completo, strlen($base));
        } elseif ($completo !== $base) {
            $base = $completo;
        }

        $linhas = [];
        foreach (array_merge(explode("\n", $base), explode("\n", $complemento)) as $linha) {
            $linha = trim($linha);
            if ($linha !== '') {
                $linhas[] = $linha;
            }
        }
        // nItemPed zerado é item sem pedido de compra: não imprime, como no DANFE clássico
        $nItemPed = trim($this->getTagValue($det, 'nItemPed'));
        if ($comItemPedido && ltrim($nItemPed, '0') !== '' && !empty($linhas)) {
            $linhas[count($linhas) - 1] .= ' (ITEM ' . $nItemPed . ')';
        }
        $nome = (string) array_shift($linhas);
        // O modelo da NT não tem a coluna do código, que o MOC (Anexo II, 3.1.7) não deixa suprimir:
        // vai no início da descrição, que quebra em linhas sem encolher a fonte.
        $codigo = $this->getTagValue($prod, 'cProd');
        $nome = $codigo === '' ? $nome : $codigo . ' - ' . $nome;

        return [$nome, implode("\n", $linhas)];
    }

    /**
     * @param float $w
     * @return float[]
     */
    protected function colunasItem($w)
    {
        // Descrição mais larga que no modelo vertical da NT 2026.010: as demais colunas ficam com o que
        // os seus valores pedem em 6 pt (a última, valor dos tributos, fica com o resto). No retrato:
        // 58 | 12 | 13 | 15 | 14 | 23 | 31 | 40 mm. Alíquotas e valores não encolhem: é o que os pares
        // com alíquota efetiva de 4 casas e os de retenção da monofasia precisam para caber na linha.
        $partes = [0.282, 0.058, 0.063, 0.073, 0.068, 0.112, 0.15];
        $cols = [];
        $usado = 0;
        foreach ($partes as $parte) {
            $largura = round($w * $parte, 0);
            $cols[] = $largura;
            $usado += $largura;
        }
        $cols[] = $w - $usado;

        return $cols;
    }

    /**
     * Base, alíquota e valor do item em texto, uma string por linha impressa ("ROTULO valor", os
     * pares separados por " / "). É a leitura em texto de gradeTributosItem().
     *
     * @param \DOMElement $det
     * @return array{bases: string[], aliquotas: string[], valores: string[]}
     */
    protected function tributosItem($det)
    {
        $texto = ['bases' => [], 'aliquotas' => [], 'valores' => []];
        foreach ($this->gradeTributosItem($det) as $nome => $grade) {
            foreach ($grade['linhas'] as $linha) {
                $celulas = [];
                foreach ([$linha['esq'], $linha['par'] ? $linha['dir'] : null] as $celula) {
                    if ($celula !== null) {
                        $celulas[] = $celula[0] . ' ' . $celula[1];
                    }
                }
                $texto[$nome][] = implode(' / ', $celulas);
            }
        }

        return $texto;
    }

    /**
     * Base, alíquota e valor do item no modelo da NT 2026.010 (item 4.3): cada célula leva o
     * rótulo do tributo e só entra o que existe no XML. Bases uma por linha (ICMS, IBS / CBS,
     * IS, IPI); alíquotas e valores em pares, cada tributo no seu lado do modelo: ICMS | CBS,
     * IBS UF | IPI, IBS MUN | IS. Monofasia (CST 620) vem de gIBSCBSMono, que não tem gIBSCBS:
     * a padrão ocupa os lugares de CBS, IBS UF e IBS MUN; retenção e retido anteriormente
     * entram depois, também em pares.
     *
     * Cada linha é ['par' => bool, 'esq' => [rótulo, valor]|null, 'dir' => [rótulo, valor]|null];
     * 'par' falso é uma célula na largura toda da coluna.
     *
     * @param \DOMElement $det
     * @return array<string, array{linhas: array<int, array<string, mixed>>, wEsq: float, sep: float}>
     */
    protected function gradeTributosItem($det)
    {
        $imposto = $det->getElementsByTagName('imposto')->item(0);
        $icms = $imposto ? $imposto->getElementsByTagName('ICMS')->item(0) : null;
        $ipi = $imposto ? $imposto->getElementsByTagName('IPI')->item(0) : null;
        $is = $this->primeiroFilho($imposto, 'IS');
        $ibscbs = $this->primeiroFilho($imposto, 'IBSCBS');
        $gIbsCbs = $this->primeiroFilho($ibscbs, 'gIBSCBS');
        $gIbsUf = $this->primeiroFilho($gIbsCbs, 'gIBSUF');
        $gIbsMun = $this->primeiroFilho($gIbsCbs, 'gIBSMun');
        $gCbs = $this->primeiroFilho($gIbsCbs, 'gCBS');

        $bases = [
            ['ICMS', $this->textoNumero($icms, 'vBC')],
            ['IBS / CBS', $this->textoNumero($gIbsCbs, 'vBC')],
            ['IS', $this->textoNumero($is, 'vBCIS')],
            ['IPI', $this->textoNumero($ipi, 'vBC')],
        ];
        $prod = $det->getElementsByTagName('prod')->item(0);
        $unidade = $prod ? $this->getTagValue($prod, 'uTrib') : '';
        $mono = $this->tributosMonoItem($this->primeiroFilho($ibscbs, 'gIBSCBSMono'), $unidade);
        // A monofasia padrão ocupa as posições de CBS, IBS UF e IBS MUN do modelo (o item
        // monofásico não tem gIBSCBS): o que vier do tributo normal tem preferência.
        $cbsMono = function ($indice) use ($mono) {
            return $this->celulaPresente($mono[0][$indice], ['CBS']);
        };
        $ibsUfMono = function ($indice) use ($mono) {
            return $this->celulaPresente($mono[0][$indice], ['IBS UF', 'IBS']);
        };
        $ibsMunMono = function ($indice) use ($mono) {
            return $this->celulaPresente($mono[0][$indice], ['IBS MUN']);
        };
        $ou = function (array $celula, array $reserva) {
            return $celula[1] !== '' ? $celula : $reserva;
        };

        // cada linha: [lado esquerdo, lado direito]
        $aliquotas = [
            [
                ['ICMS', $this->textoPercentual($icms, 'pICMS')],
                $ou(['CBS', $this->textoPercentual($gCbs, 'pCBS')], $cbsMono(1)),
            ],
            [
                $ou(['IBS UF', $this->textoPercentual($gIbsUf, 'pIBSUF')], $ibsUfMono(1)),
                ['IPI', $this->textoPercentual($ipi, 'pIPI')],
            ],
            [
                $ou(['IBS MUN', $this->textoPercentual($gIbsMun, 'pIBSMun')], $ibsMunMono(1)),
                ['IS', $this->textoPercentual($is, 'pIS')],
            ],
        ];
        $valores = [
            [
                ['ICMS', $this->textoNumero($icms, 'vICMS')],
                $ou(['CBS', $this->textoNumero($gCbs, 'vCBS')], $cbsMono(2)),
            ],
            [
                $ou(['IBS UF', $this->textoNumero($gIbsUf, 'vIBSUF')], $ibsUfMono(2)),
                ['IPI', $this->textoNumero($ipi, 'vIPI')],
            ],
            [
                $ou(['IBS MUN', $this->textoNumero($gIbsMun, 'vIBSMun')], $ibsMunMono(2)),
                ['IS', $this->textoNumero($is, 'vIS')],
            ],
        ];

        $linhas = [
            'bases' => array_merge($this->linhasSoltas($bases), $this->linhasSoltas($mono[0][0])),
            'aliquotas' => $this->linhasEmPosicaoFixa($aliquotas),
            'valores' => $this->linhasEmPosicaoFixa($valores),
        ];
        // Retenção e retido anteriormente fecham os próprios pares: não dividem linha com o tributo normal.
        foreach ([$mono[1], $mono[2]] as $grupo) {
            $linhas['bases'] = array_merge($linhas['bases'], $this->linhasSoltas($grupo[0]));
            $linhas['aliquotas'] = array_merge($linhas['aliquotas'], $this->linhasEmSequencia($grupo[1]));
            $linhas['valores'] = array_merge($linhas['valores'], $this->linhasEmSequencia($grupo[2]));
        }

        $cols = $this->colunasItem($this->larguraUtil(1));

        return [
            'bases' => $this->ajustarColuna($linhas['bases'], $cols[5]),
            'aliquotas' => $this->ajustarColuna($linhas['aliquotas'], $cols[6]),
            'valores' => $this->ajustarColuna($linhas['valores'], $cols[7]),
        ];
    }

    /**
     * Primeira célula com valor entre as de rótulo indicado; sem nenhuma, uma célula vazia.
     *
     * @param array<int, array{0: string, 1: string}> $celulas
     * @param string[] $rotulos
     * @return array{0: string, 1: string}
     */
    protected function celulaPresente(array $celulas, array $rotulos)
    {
        foreach ($celulas as $celula) {
            if ($celula[1] !== '' && in_array($celula[0], $rotulos, true)) {
                return $celula;
            }
        }

        return [$rotulos[0], ''];
    }

    /**
     * Uma célula por linha, na largura toda da coluna; valor vazio (fora do XML) não entra.
     *
     * @param array<int, array{0: string, 1: string}> $celulas
     * @return array<int, array<string, mixed>>
     */
    protected function linhasSoltas(array $celulas)
    {
        $linhas = [];
        foreach ($celulas as $celula) {
            if ($celula[1] !== '') {
                $linhas[] = ['par' => false, 'esq' => $celula, 'dir' => null];
            }
        }

        return $linhas;
    }

    /**
     * Pares nos lados do modelo: cada tributo fica sempre no seu lado da barra (ICMS, IBS UF e
     * IBS MUN à esquerda; CBS, IPI e IS à direita). O que não existe no XML não é impresso e não
     * reserva linha: cada lado é preenchido de cima para baixo. Com todos os tributos no item,
     * o resultado é o do modelo (ICMS | CBS, IBS UF | IPI, IBS MUN | IS).
     *
     * @param array<int, array{0: array{0: string, 1: string}, 1: array{0: string, 1: string}}> $pares
     * @return array<int, array<string, mixed>>
     */
    protected function linhasEmPosicaoFixa(array $pares)
    {
        $esq = [];
        $dir = [];
        foreach ($pares as $par) {
            if ($par[0][1] !== '') {
                $esq[] = $par[0];
            }
            if ($par[1][1] !== '') {
                $dir[] = $par[1];
            }
        }
        $linhas = [];
        for ($i = 0; $i < max(count($esq), count($dir)); $i++) {
            $linhas[] = ['par' => true, 'esq' => $esq[$i] ?? null, 'dir' => $dir[$i] ?? null];
        }

        return $linhas;
    }

    /**
     * Células que existem no XML, duas por linha, na ordem recebida (grupos da monofasia).
     *
     * @param array<int, array{0: string, 1: string}> $celulas
     * @return array<int, array<string, mixed>>
     */
    protected function linhasEmSequencia(array $celulas)
    {
        $presentes = [];
        foreach ($celulas as $celula) {
            if ($celula[1] !== '') {
                $presentes[] = $celula;
            }
        }
        $linhas = [];
        for ($i = 0; $i < count($presentes); $i += 2) {
            $linhas[] = ['par' => true, 'esq' => $presentes[$i], 'dir' => $presentes[$i + 1] ?? null];
        }

        return $linhas;
    }

    /**
     * Divide a coluna dos pares em lado esquerdo, barra e lado direito. A divisão é fixa (a barra
     * fica na mesma posição em todos os itens); se algum par do item não couber nela, a divisão
     * acompanha o maior texto de cada lado; a célula que ainda assim não couber no seu lado vai
     * sozinha na linha, para a fonte não encolher abaixo de 6 pt.
     *
     * @param array<int, array<string, mixed>> $linhas
     * @param float $w largura da coluna em mm
     * @return array{linhas: array<int, array<string, mixed>>, wEsq: float, sep: float}
     */
    protected function ajustarColuna(array $linhas, $w)
    {
        $aFont = ['font' => $this->fontePadrao, 'size' => 6, 'style' => ''];
        $this->pdf->setFont($aFont['font'], $aFont['style'], $aFont['size']);
        $sep = round($this->pdf->getStringWidth('/') + 0.4, 2);
        $util = $w - $sep;
        // o lado esquerdo leva os rótulos mais longos do modelo (IBS UF, IBS MUN)
        $wEsq = round($util * 0.58, 2);

        $precisa = function ($celula) use ($aFont) {
            return $celula === null ? 0.0 : $this->pdf->larguraRotulado($celula[0], $celula[1], $aFont);
        };
        $maiorEsq = 0.0;
        $maiorDir = 0.0;
        foreach ($linhas as $linha) {
            if ($linha['par']) {
                $maiorEsq = max($maiorEsq, $precisa($linha['esq']));
                $maiorDir = max($maiorDir, $precisa($linha['dir']));
            }
        }
        if (($maiorEsq > $wEsq || $maiorDir > $util - $wEsq) && $maiorEsq + $maiorDir <= $util) {
            $wEsq = round($maiorEsq + ($util - $maiorEsq - $maiorDir) * 0.58, 2);
        }

        $ajustadas = [];
        foreach ($linhas as $linha) {
            $cabe = !$linha['par'] || ($precisa($linha['esq']) <= $wEsq && $precisa($linha['dir']) <= $util - $wEsq);
            if ($cabe) {
                $ajustadas[] = $linha;
                continue;
            }
            foreach ([$linha['esq'], $linha['dir']] as $celula) {
                if ($celula !== null) {
                    $ajustadas[] = ['par' => false, 'esq' => $celula, 'dir' => null];
                }
            }
        }

        return ['linhas' => $ajustadas, 'wEsq' => $wEsq, 'sep' => $sep];
    }

    /**
     * Monofasia do item em três grupos de [bases, alíquotas, valores]: padrão, retenção
     * (gMonoReten) e retido anteriormente (gMonoRet). Ad valorem traz base em R$ e
     * alíquota %; ad rem, quantidade e R$ por unidade. O padrão segue a ordem do modelo.
     *
     * @param \DOMElement|null $mono gIBSCBSMono
     * @param string $unidade uTrib do item: unidade da base e da alíquota ad rem
     * @return array<int, array<int, array<int, array{0: string, 1: string}>>>
     */
    protected function tributosMonoItem($mono, $unidade = '')
    {
        $vazio = [[[], [], []], [[], [], []], [[], [], []]];
        if (empty($mono)) {
            return $vazio;
        }
        $ibs = $this->primeiroFilho($mono, 'gIBSMonoAdValorem') ?: $this->primeiroFilho($mono, 'gIBSMonoAdRem');
        $cbs = $this->primeiroFilho($mono, 'gCBSMonoAdValorem') ?: $this->primeiroFilho($mono, 'gCBSMonoAdRem');

        $ibsPad = $this->primeiroFilho($ibs, 'gMonoPadrao');
        $cbsPad = $this->primeiroFilho($cbs, 'gMonoPadrao');
        $ufMun = $this->primeiroFilho($ibsPad, 'vIBSMonoUF') !== null;
        $padrao = [
            [['MONO', $this->baseMono($ibsPad ?: $cbsPad, 'vBCMono', 'qBCMono', $unidade)]],
            [
                ['CBS', $this->textoPercentual($cbsPad, 'pAliqMonoCBS')],
                ['CBS', $this->textoAdRem($cbsPad, 'adRemCBS', $unidade)],
                ['IBS UF', $this->textoPercentual($ibsPad, 'pAliqMonoUF')],
                ['IBS', $this->textoAdRem($ibsPad, 'adRemIBS', $unidade)],
                ['IBS MUN', $this->textoPercentual($ibsPad, 'pAliqMonoMun')],
            ],
            [
                ['CBS', $this->textoNumero($cbsPad, 'vCBSMono')],
                ['IBS UF', $this->textoNumero($ibsPad, 'vIBSMonoUF')],
                ['IBS', $ufMun ? '' : $this->textoNumero($ibsPad, 'vIBSMono')],
                ['IBS MUN', $this->textoNumero($ibsPad, 'vIBSMonoMun')],
            ],
        ];

        $ibsReten = $this->primeiroFilho($ibs, 'gMonoReten');
        $cbsReten = $this->primeiroFilho($cbs, 'gMonoReten');
        $reten = [
            [['RETEN', $this->baseMono($ibsReten ?: $cbsReten, 'vBCMonoReten', 'qBCMonoReten', $unidade)]],
            [
                ['CBS RETEN', $this->textoPercentual($cbsReten, 'pAliqMonoReten')],
                ['CBS RETEN', $this->textoAdRem($cbsReten, 'adRemCBSReten', $unidade)],
                ['IBS RETEN', $this->textoPercentual($ibsReten, 'pAliqMonoReten')],
                ['IBS RETEN', $this->textoAdRem($ibsReten, 'adRemIBSReten', $unidade)],
            ],
            [
                ['CBS RETEN', $this->textoNumero($cbsReten, 'vCBSMonoReten')],
                ['IBS RETEN', $this->textoNumero($ibsReten, 'vIBSMonoReten')],
            ],
        ];

        $retAnt = [[], [], [
            ['CBS RET ANT', $this->textoNumero($this->primeiroFilho($cbs, 'gMonoRet'), 'vCBSMonoRet')],
            ['IBS RET ANT', $this->textoNumero($this->primeiroFilho($ibs, 'gMonoRet'), 'vIBSMonoRet')],
        ]];

        return [$padrao, $reten, $retAnt];
    }

    /**
     * @param \DOMElement|null $grupo
     * @param string $tagValor base em R$ (ad valorem)
     * @param string $tagQtd base em quantidade (ad rem)
     * @param string $unidade
     * @return string
     */
    protected function baseMono($grupo, $tagValor, $tagQtd, $unidade = '')
    {
        if ($this->primeiroFilho($grupo, $tagValor)) {
            return $this->textoNumero($grupo, $tagValor);
        }
        if (!$this->primeiroFilho($grupo, $tagQtd)) {
            return '';
        }

        return trim($this->textoQuantidade($grupo, $tagQtd) . ' ' . $unidade);
    }

    /**
     * Alíquota ad rem é em R$ por unidade tributável (ex.: R$ 1,0530/L), não percentual.
     *
     * @param \DOMElement|null $grupo
     * @param string $tag
     * @param string $unidade
     * @return string
     */
    protected function textoAdRem($grupo, $tag, $unidade = '')
    {
        $campo = $this->primeiroFilho($grupo, $tag);
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }

        $unidade = $unidade !== '' ? $unidade : 'un';

        return 'R$ ' . number_format((float) $campo->nodeValue, 4, ',', '.') . '/' . $unidade;
    }

    /**
     * @param \DOMElement $det
     * @return string
     */
    protected function rodapeItem($det)
    {
        $prod = $det->getElementsByTagName('prod')->item(0);
        $ncm = $prod ? $this->getTagValue($prod, 'NCM') : '';
        $classe = $this->cClassTribItem($det);
        $partes = [];
        if ($ncm !== '') {
            $partes[] = '[NCM ' . $ncm . ']';
        }
        if ($classe !== '') {
            $partes[] = '[cClassTrib ' . $classe . ']';
        }

        return implode(' ', $partes);
    }

    /**
     * @param \DOMElement|null $grupo
     * @param string $tagCheia
     * @return string
     */
    protected function textoPercentual($grupo, $tagCheia)
    {
        $numero = $this->textoAliquota($grupo, $tagCheia);

        return $numero === '' ? '' : $numero . '%';
    }

    /**
     * CST do item: o do ICMS (CST, ou CSOSN no Simples Nacional), sem a origem da mercadoria. Só
     * quando o item não tem ICMS (serviço com ISSQN, por exemplo) vai o CST do IBS/CBS.
     *
     * @param \DOMElement $det
     * @return string
     */
    protected function cstItem($det)
    {
        $imposto = $det->getElementsByTagName('imposto')->item(0);
        $icms = $this->primeiroFilho($imposto, 'ICMS');
        $cst = $this->getTagValue($icms, 'CST');
        if ($cst === '') {
            $cst = $this->getTagValue($icms, 'CSOSN');
        }
        if ($cst !== '') {
            return $cst;
        }

        return $this->getTagValue($this->primeiroFilho($imposto, 'IBSCBS'), 'CST');
    }

    /**
     * @param \DOMElement $det
     * @return string
     */
    protected function cClassTribItem($det)
    {
        $imposto = $det->getElementsByTagName('imposto')->item(0);
        $ibscbs = $this->primeiroFilho($imposto, 'IBSCBS');

        return $this->getTagValue($ibscbs, 'cClassTrib');
    }

    /**
     * Com gRed, a alíquota impressa é a efetiva. Sem a tag, usa a alíquota cheia.
     *
     * @param \DOMElement|null $grupo
     * @param string $tagCheia
     * @return string
     */
    protected function textoAliquota($grupo, $tagCheia)
    {
        if (empty($grupo)) {
            return '';
        }
        $gRed = $this->primeiroFilho($grupo, 'gRed');
        $origem = empty($gRed) ? $grupo : $gRed;
        $tag = empty($gRed) ? $tagCheia : 'pAliqEfet';
        $campo = $this->primeiroFilho($origem, $tag) ?: $origem->getElementsByTagName($tag)->item(0);
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }
        // Alíquotas são 3v2-4: até 4 casas (0,0723% não vira 0,07%), mínimo 2.
        $texto = number_format((float) $campo->nodeValue, 4, ',', '.');

        return preg_replace('/(,\d\d)0{1,2}$/', '$1', $texto);
    }

    /**
     * @param \DOMNode|null $node
     * @param string $tag
     * @return string
     */
    protected function textoNumero($node, $tag)
    {
        if (empty($node)) {
            return '';
        }
        $direto = $this->primeiroFilho($node, $tag);
        $campo = $direto ?: $node->getElementsByTagName($tag)->item(0);
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }

        return number_format((float) $campo->nodeValue, 2, ',', '.');
    }

    /**
     * @param \DOMNode|null $node
     * @param string $tag
     * @return string
     */
    protected function textoQuantidade($node, $tag)
    {
        if (empty($node)) {
            return '';
        }
        $campo = $this->primeiroFilho($node, $tag);
        if (empty($campo)) {
            $campo = $node->getElementsByTagName($tag)->item(0);
        }
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }
        // até as casas de setQComCasasDec() (padrão 4), sem zeros à direita
        $texto = number_format((float) $campo->nodeValue, max(0, (int) $this->qComCasasDec), ',', '.');

        return strpos($texto, ',') === false ? $texto : rtrim(rtrim($texto, '0'), ',');
    }

    /**
     * Valor unitário: o XML traz até 10 casas e o total do item só fecha com elas. Sai com as casas
     * de setVUnComCasasDec() (padrão 4), sem os zeros além da 2ª casa: 50,00; 0,0053; 1,2345.
     *
     * @param \DOMNode|null $node
     * @param string $tag
     * @return string
     */
    protected function textoValorUnitario($node, $tag)
    {
        if (empty($node)) {
            return '';
        }
        $campo = $this->primeiroFilho($node, $tag) ?: $node->getElementsByTagName($tag)->item(0);
        if (empty($campo) || $campo->nodeValue === '') {
            return '';
        }
        $casas = max(2, (int) $this->vUnComCasasDec);
        $texto = number_format((float) $campo->nodeValue, $casas, ',', '.');

        return preg_replace('/(,\d\d\d*?)0+$/', '$1', $texto);
    }

    /**
     * @param \DOMNode|null $node
     * @param string $nome
     * @return \DOMElement|null
     */
    protected function primeiroFilho($node, $nome)
    {
        if (empty($node) || empty($node->childNodes)) {
            return null;
        }
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE && $child->localName === $nome) {
                return $child;
            }
        }

        return null;
    }

    /**
     * @param string $crt
     * @return string
     */
    protected function rotuloCrt($crt)
    {
        $mapa = [
            '1' => '1 - Simples Nacional',
            '2' => '2 - Simples Nacional, excesso',
            '3' => '3 - Regime Normal',
            '4' => '4 - MEI',
        ];

        return isset($mapa[$crt]) ? $mapa[$crt] : (string) $crt;
    }

    /**
     * @param int|string $pag
     * @return float
     */
    protected function larguraUtil($pag)
    {
        if ($this->orientacao === 'P' || (int) $pag !== 1) {
            return $this->wPrint;
        }

        return $this->wPrint - $this->wCanhoto;
    }
}
