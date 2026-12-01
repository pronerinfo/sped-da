<?php

namespace NFePHP\DA\NFe;

use NFePHP\DA\Legacy\Pdf;

/**
 * Pdf da DanfeRtc: respiro entre o texto e a borda. Vale também para os quadros
 * herdados da Danfe, sem alterar o desenho nem o alinhamento dela.
 */
class DanfeRtcPdf extends Pdf
{
    /** Respiro horizontal e acima da linha de base, em mm. */
    const RESPIRO_X = 0.5;
    const RESPIRO_Y = 0.6;

    public function textBox(
        $x,
        $y,
        $w,
        $h,
        $text = '',
        $aFont = ['font' => 'Times', 'size' => 8, 'style' => ''],
        $vAlign = 'T',
        $hAlign = 'L',
        $border = true,
        $link = '',
        $force = true,
        $hmax = 0,
        $vOffSet = 0,
        $fill = false
    ) {
        if (is_int($text) || is_float($text)) {
            $text = (string) $text;
        }
        if (!is_string($text) || trim($text) === '') {
            return parent::textBox(
                $x,
                $y,
                $w,
                $h,
                $text,
                $aFont,
                $vAlign,
                $hAlign,
                $border,
                $link,
                $force,
                $hmax,
                $vOffSet,
                $fill
            );
        }
        // A borda fica onde estava, desenhada como no Pdf::textBox(); só o texto se afasta dela.
        if ($border && $fill) {
            $this->roundedRect($x, $y, $w, $h, 0.8, '1234', 'DF');
        } elseif ($border) {
            $this->roundedRect($x, $y, $w, $h, 0.8, '1234', 'D');
        } elseif ($fill) {
            $this->rect($x, $y, $w, $h, 'F');
        }
        // Valor de campo (negrito na base da caixa) sobe e desgruda da linha. A fatura
        // (7 pt) empilha rótulo e valor e fica como está.
        $valor = $vAlign === 'B' && ($aFont['style'] ?? '') === 'B' && $aFont['size'] >= 8;
        $hTexto = $valor ? $h - self::RESPIRO_Y : $h;
        $alt = parent::textBox(
            $x + self::RESPIRO_X,
            $y,
            $w - 2 * self::RESPIRO_X,
            $hTexto,
            $text,
            $aFont,
            $vAlign,
            $hAlign,
            0,
            $link,
            $force,
            $hmax,
            $vOffSet,
            false
        );

        return $alt;
    }

    /** Folga mínima somada dos dois lados do pontilhado, em mm. */
    const FOLGA_PONTILHADO = 0.1;

    /**
     * "RÓTULO.....valor" numa linha, como nos itens do modelo da NT 2026.010: rótulo à esquerda,
     * valor à direita e pontilhado preenchendo o espaço entre os dois. Não soma o respiro do
     * textBox() desta classe: fica só a margem de 0,5 mm do Pdf::textBox() em cada lado.
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param string $rotulo
     * @param string $valor
     * @param array $aFont
     * @return void
     */
    public function textoRotulado($x, $y, $w, $h, $rotulo, $valor, $aFont)
    {
        $this->setFont($aFont['font'], $aFont['style'], $aFont['size']);
        $wRotulo = $this->getStringWidth($rotulo);
        $livre = $w - 1 - $wRotulo - $this->getStringWidth($valor);
        $ponto = $this->getStringWidth('.');
        $pontos = $ponto > 0 ? (int) floor(($livre - self::FOLGA_PONTILHADO) / $ponto) : 0;
        parent::textBox($x, $y, $w, $h, $rotulo, $aFont, 'T', 'L', 0, '');
        parent::textBox($x, $y, $w, $h, $valor, $aFont, 'T', 'R', 0, '');
        if ($pontos > 0) {
            // centralizado no vão: a sobra menor que um ponto se divide entre os dois lados
            parent::textBox($x + 0.5 + $wRotulo, $y, $livre, $h, str_repeat('.', $pontos), $aFont, 'T', 'C', 0, '');
        }
    }

    /**
     * Largura mínima, em mm, para textoRotulado() caber sem encolher a fonte: rótulo, valor,
     * as duas margens e ao menos um ponto entre eles.
     *
     * @param string $rotulo
     * @param string $valor
     * @param array $aFont
     * @return float
     */
    public function larguraRotulado($rotulo, $valor, $aFont)
    {
        $this->setFont($aFont['font'], $aFont['style'], $aFont['size']);

        return $this->getStringWidth($rotulo) + $this->getStringWidth($valor) + $this->getStringWidth('.')
            + 1 + self::FOLGA_PONTILHADO;
    }

    /**
     * Texto sem borda e sem o respiro do textBox() desta classe (separador dos pares de tributo).
     *
     * @param float $x
     * @param float $y
     * @param float $w
     * @param float $h
     * @param string $texto
     * @param array $aFont
     * @param string $hAlign
     * @return void
     */
    public function textoSimples($x, $y, $w, $h, $texto, $aFont, $hAlign = 'C')
    {
        parent::textBox($x, $y, $w, $h, $texto, $aFont, 'T', $hAlign, 0, '');
    }
}
