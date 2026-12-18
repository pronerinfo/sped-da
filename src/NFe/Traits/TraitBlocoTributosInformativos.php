<?php

namespace NFePHP\DA\NFe\Traits;

use NFePHP\DA\Legacy\Pdf;

/**
 * Bloco "TRIBUTOS MERAMENTE INFORMATIVOS" da NFC-e.
 *
 * Manual de Padrões Técnicos do DANFE NFC-e e QR Code, versão 6.1 (dezembro/2026), item 3.1.3:
 * logo depois do "Valor a Pagar" e das formas de pagamento vão os totais de CBS, IBS e IS que
 * estão no XML. Tributo sem valor informado pode ser omitido e nada é estimado. O bloco só é
 * impresso quando o XML traz os grupos da reforma tributária (IBSCBSTot ou ISTot).
 *
 * As duas frases finais são as que aparecem em todas as figuras do manual. O subtítulo das
 * figuras não é impresso: uma diz "Já incluídos no valor a pagar" e a outra "não compõem o
 * valor a pagar".
 */
trait TraitBlocoTributosInformativos
{
    protected $blocoTribH = 0.0;
    protected $exibirTributosItem = true;
    protected $tituloTributosInformativos = 'TRIBUTOS MERAMENTE INFORMATIVOS';
    protected $notaTributosInformativos = "Valores exibidos apenas para transparência tributária.\n"
        . "Não alteram o valor total da NF-e nem o valor a pagar.";

    /**
     * Totais de ICMS, CBS, IBS e IS do XML, na ordem de impressão.
     * CBS e IBS aparecem sempre que o grupo IBSCBSTot existe (mesmo zerados); o ICMS, o IS e os
     * valores da tributação monofásica só quando são maiores que zero.
     *
     * @return array lista de [rótulo, valor formatado]
     */
    protected function tributosInformativos()
    {
        $tot = $this->dom->getElementsByTagName('IBSCBSTot')->item(0);
        $isTot = $this->dom->getElementsByTagName('ISTot')->item(0);
        $lista = [];
        // ICMS próprio da nota: o manual só cita CBS, IBS e IS, o ICMS entra por opção do emitente
        $icmsTot = $this->dom->getElementsByTagName('ICMSTot')->item(0);
        if ((float) $this->getTagValue($icmsTot, 'vICMS') > 0) {
            $lista[] = ['ICMS', $this->valorTributoInformativo($icmsTot, 'vICMS')];
        }
        if (!empty($tot)) {
            $lista[] = ['CBS', $this->valorTributoInformativo($tot, 'vCBS')];
            $temUf = $tot->getElementsByTagName('vIBSUF')->length > 0;
            $temMun = $tot->getElementsByTagName('vIBSMun')->length > 0;
            if ($temUf || $temMun) {
                $lista[] = ['IBS UF', $this->valorTributoInformativo($tot, 'vIBSUF')];
                $lista[] = ['IBS Mun', $this->valorTributoInformativo($tot, 'vIBSMun')];
            } else {
                $lista[] = ['IBS', $this->valorTributoInformativo($tot, 'vIBS')];
            }
        }
        if ((float) $this->getTagValue($isTot, 'vIS') > 0) {
            $lista[] = ['IS', $this->valorTributoInformativo($isTot, 'vIS')];
        }
        $monofasicos = [
            'vCBSMono' => 'CBS Monof.',
            'vIBSMono' => 'IBS Monof.',
            'vCBSMonoReten' => 'CBS Monof. Reten.',
            'vIBSMonoReten' => 'IBS Monof. Reten.',
            'vCBSMonoRet' => 'CBS Monof. Ret. Ant.',
            'vIBSMonoRet' => 'IBS Monof. Ret. Ant.',
        ];
        foreach ($monofasicos as $tag => $rotulo) {
            if ((float) $this->getTagValue($tot, $tag) > 0) {
                $lista[] = [$rotulo, $this->valorTributoInformativo($tot, $tag)];
            }
        }
        return $lista;
    }

    /**
     * Linhas de valores do bloco: "CBS R$ 0,90  |  IBS UF R$ 0,05  |  IBS Mun R$ 0,05".
     * Cada linha recebe quantos tributos couberem na largura; um tributo nunca é partido.
     *
     * @param Pdf $pdf
     * @param float $largura
     * @return array
     */
    protected function linhasTributosInformativos(Pdf $pdf, $largura)
    {
        $fonte = $this->fontesTributosInformativos()['valores'];
        $pdf->setFont($fonte['font'], $fonte['style'], $fonte['size']);
        $textos = [];
        foreach ($this->tributosInformativos() as $tributo) {
            $textos[] = $tributo[0] . ' R$ ' . $tributo[1];
        }
        return $this->repartirEmLinhas($pdf, $textos, '  |  ', $largura, true);
    }

    /**
     * Liga ou desliga a linha de CBS, IBS e IS abaixo de cada item (facultativa pelo manual).
     * O bloco de totais depois do valor a pagar não depende desta opção.
     *
     * @param bool $flag
     */
    public function setExibirTributosItem($flag = true)
    {
        $this->exibirTributosItem = (bool) $flag;
    }

    /**
     * ICMS, CBS, IBS e IS de um item, só os que têm valor maior que zero no XML.
     * Inclui os totais da tributação monofásica do item. O ICMS é o próprio da operação (vICMS):
     * o manual do DANFE NFC-e só cita CBS, IBS e IS, o ICMS entra por opção do emitente.
     *
     * @param \DOMElement $det
     * @return array lista de [rótulo, valor formatado]
     */
    protected function tributosDoItem($det)
    {
        $imposto = $det->getElementsByTagName('imposto')->item(0);
        if (empty($imposto)) {
            return [];
        }
        $ibscbs = $imposto->getElementsByTagName('IBSCBS')->item(0);
        $grupo = !empty($ibscbs) ? $ibscbs->getElementsByTagName('gIBSCBS')->item(0) : null;
        $ibs = (float) $this->getTagValue($grupo, 'vIBS');
        if (!empty($grupo) && $grupo->getElementsByTagName('vIBS')->length === 0) {
            $ibs = (float) $this->getTagValue($grupo, 'vIBSUF') + (float) $this->getTagValue($grupo, 'vIBSMun');
        }
        $valores = [
            'ICMS' => (float) $this->getTagValue($imposto->getElementsByTagName('ICMS')->item(0), 'vICMS'),
            'CBS' => (float) $this->getTagValue($grupo, 'vCBS'),
            'IBS' => $ibs,
            'IS' => (float) $this->getTagValue($imposto->getElementsByTagName('IS')->item(0), 'vIS'),
            'CBS Monof.' => (float) $this->getTagValue($ibscbs, 'vTotCBSMonoItem'),
            'IBS Monof.' => (float) $this->getTagValue($ibscbs, 'vTotIBSMonoItem'),
        ];
        $lista = [];
        foreach ($valores as $rotulo => $valor) {
            if ($valor > 0) {
                $lista[] = [$rotulo, number_format($valor, 2, ',', '.')];
            }
        }
        return $lista;
    }

    /**
     * Linha(s) "Meramente informativo   ICMS R$ 170,00   CBS R$ 9,00   IBS R$ 1,00   IS R$ 1,00" de um item.
     * Vazio quando a opção está desligada ou o item não tem ICMS, CBS, IBS nem IS com valor.
     *
     * @param Pdf $pdf
     * @param \DOMElement $det
     * @param float $largura
     * @return array
     */
    protected function linhasTributosItem(Pdf $pdf, $det, $largura)
    {
        if (!$this->exibirTributosItem) {
            return [];
        }
        $tributos = $this->tributosDoItem($det);
        if (empty($tributos)) {
            return [];
        }
        $textos = ['Meramente informativo'];
        foreach ($tributos as $tributo) {
            $textos[] = $tributo[0] . ' R$ ' . $tributo[1];
        }
        $fonte = $this->fonteTributosItem();
        $pdf->setFont($fonte['font'], $fonte['style'], $fonte['size']);
        // espaço não separável: o Pdf::textBox junta espaços comuns seguidos num só
        return $this->repartirEmLinhas($pdf, $textos, "\u{00A0}\u{00A0}\u{00A0}", $largura, true);
    }

    /**
     * @return array fonte da linha de tributos do item: itálico, um pouco menor que a do item
     */
    protected function fonteTributosItem()
    {
        return ['font' => $this->fontePadrao, 'size' => $this->paperwidth < 70 ? 4.5 : 6, 'style' => 'I'];
    }

    /**
     * Junta os textos com o separador em quantas linhas forem precisas para caber na largura,
     * sem partir nenhum deles. A fonte de medida já deve estar definida no $pdf.
     *
     * @param Pdf $pdf
     * @param array $textos
     * @param string $separador
     * @param float $largura
     * @param bool $equilibrar reparte por igual quando passa de uma linha (2 + 2 em vez de 3 + 1)
     * @return array
     */
    protected function repartirEmLinhas(Pdf $pdf, array $textos, $separador, $largura, $equilibrar)
    {
        $cabe = function ($texto) use ($pdf, $largura) {
            return $pdf->getStringWidth(mb_convert_encoding($texto, 'ISO-8859-1', 'UTF-8')) <= $largura - 0.5;
        };
        $linhas = [];
        $atual = '';
        foreach ($textos as $texto) {
            $tentativa = $atual === '' ? $texto : $atual . $separador . $texto;
            if ($atual !== '' && !$cabe($tentativa)) {
                $linhas[] = $atual;
                $atual = $texto;
            } else {
                $atual = $tentativa;
            }
        }
        if ($atual !== '') {
            $linhas[] = $atual;
        }
        if (!$equilibrar || count($linhas) < 2) {
            return $linhas;
        }
        $equilibradas = [];
        foreach (array_chunk($textos, (int) ceil(count($textos) / count($linhas))) as $grupo) {
            $linha = implode($separador, $grupo);
            if (!$cabe($linha)) {
                return $linhas;
            }
            $equilibradas[] = $linha;
        }
        return $equilibradas;
    }

    /**
     * Peças do bloco, de cima para baixo. A mesma lista serve para medir e para desenhar,
     * assim a altura do papel sempre bate com o que é impresso.
     *
     * @param Pdf $pdf
     * @return array lista de ['texto' => string, 'fonte' => array, 'antes' => float]
     */
    protected function pecasTributosInformativos(Pdf $pdf)
    {
        $largura = $this->paperwidth - (2 * $this->margem) - 2;
        $linhas = $this->linhasTributosInformativos($pdf, $largura);
        if (empty($linhas)) {
            return [];
        }
        $fontes = $this->fontesTributosInformativos();
        $pecas = [['texto' => $this->tituloTributosInformativos, 'fonte' => $fontes['titulo'], 'antes' => 0.6]];
        foreach ($linhas as $i => $linha) {
            $pecas[] = ['texto' => $linha, 'fonte' => $fontes['valores'], 'antes' => $i === 0 ? 0.8 : 0.3];
        }
        $pecas[] = ['texto' => $this->notaTributosInformativos, 'fonte' => $fontes['nota'], 'antes' => 0.8];
        return $pecas;
    }

    /**
     * Desenha o bloco a partir de $y e devolve a posição seguinte.
     * Sem os grupos da reforma no XML nada é impresso.
     *
     * @param float $y
     * @return float
     */
    protected function blocoTributosInformativos($y)
    {
        $pecas = $this->pecasTributosInformativos($this->pdf);
        if (empty($pecas)) {
            return $y;
        }
        $yCaixa = $y + 1;
        $yTexto = $yCaixa;
        foreach ($pecas as $peca) {
            $yTexto += $peca['antes'];
            $yTexto += $this->pdf->textBox(
                $this->margem + 1,
                $yTexto,
                $this->wPrint - 2,
                3,
                $peca['texto'],
                $peca['fonte'],
                'T',
                'C',
                false,
                '',
                false
            );
        }
        $hCaixa = $yTexto + 1.2 - $yCaixa;
        $this->pdf->rect($this->margem, $yCaixa, $this->wPrint, $hCaixa);
        return $y + $this->blocoTribH;
    }

    /**
     * Altura do bloco em mm (zero quando não há tributo a informar).
     *
     * @return float
     */
    protected function calculateHeightTributosInformativos()
    {
        $pdf = new Pdf('P', 'mm', [$this->paperwidth, 100]);
        $pecas = $this->pecasTributosInformativos($pdf);
        if (empty($pecas)) {
            return 0.0;
        }
        $largura = $this->paperwidth - (2 * $this->margem) - 2;
        $altura = 1; // respiro acima da caixa
        foreach ($pecas as $peca) {
            $fonte = $peca['fonte'];
            $pdf->setFont($fonte['font'], $fonte['style'], $fonte['size']);
            // mesmo cálculo do Pdf::textBox: cada linha ocupa o tamanho da fonte, em mm
            $texto = mb_convert_encoding($peca['texto'], 'ISO-8859-1', 'UTF-8');
            $altura += $peca['antes'] + $pdf->wordWrap($texto, $largura) * ($fonte['size'] * 25.4 / 72);
        }
        return round($altura + 1.2 + 1.5, 2); // base da caixa + respiro abaixo
    }

    /**
     * @return array fontes do título, dos valores e da nota, conforme a largura do papel
     */
    protected function fontesTributosInformativos()
    {
        $estreito = $this->paperwidth < 70;
        return [
            'titulo' => ['font' => $this->fontePadrao, 'size' => $estreito ? 7 : 8, 'style' => 'B'],
            'valores' => ['font' => $this->fontePadrao, 'size' => $estreito ? 6 : 7, 'style' => ''],
            'nota' => ['font' => $this->fontePadrao, 'size' => $estreito ? 5 : 6, 'style' => ''],
        ];
    }

    /**
     * @param \DOMElement|null $grupo
     * @param string $tag
     * @return string valor com duas casas, vírgula decimal e ponto de milhar
     */
    protected function valorTributoInformativo($grupo, $tag)
    {
        return number_format((float) $this->getTagValue($grupo, $tag), 2, ',', '.');
    }
}
