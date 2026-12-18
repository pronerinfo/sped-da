<?php

namespace NFePHP\DA\NFe\Traits;

use NFePHP\DA\Legacy\Pdf;

/**
 * Bloco Informações sobre impostos aproximados
 */
trait TraitBlocoIX
{
    protected function blocoIX($y)
    {
        $valor = $this->getTagValue($this->ICMSTot, 'vTotTrib');
        $trib = !empty($valor) ? number_format((float) $valor, 2, ',', '.') : '-----';
        $texto = "Tributos totais Incidentes (Lei Federal 12.741/2012): R$ {$trib}";
        $aFont = ['font'=> $this->fontePadrao, 'size' => 7, 'style' => ''];
        $this->pdf->textBox(
            $this->margem,
            $y,
            $this->wPrint,
            $this->bloco9H,
            $texto,
            $aFont,
            'T',
            'C',
            false,
            '',
            true
        );
        if ($this->paperwidth < 70) {
            $aFont = ['font'=> $this->fontePadrao, 'size' => 5, 'style' => ''];
        }
        $y += 3;
        $infCpl = trim(str_replace(";", "\n", (string) $this->infCpl));
        $altura = 0;
        if ($infCpl !== '') {
            $altura = $this->pdf->textBox(
                $this->margem,
                $y,
                $this->wPrint,
                $this->bloco9H-4,
                $infCpl,
                $aFont,
                'T',
                'L',
                false,
                '',
                false
            );
        }
        $linhas = $this->linhasTextoExtra($this->pdf);
        if (!empty($linhas)) {
            // o que não está no XML da NFC-e (ex.: comprovante do cartão) vai depois do fim do
            // DANFE NFC-e, logo após as mensagens do contribuinte (manual do DANFE NFC-e, item 3.1.9)
            $fonte = $this->fonteTextoExtra();
            $passo = $this->passoTextoExtra();
            $y += $altura + 1.5;
            $this->pdf->dashedHLine($this->margem, $y, $this->wPrint, 0.1, 30);
            $y += 2;
            foreach ($linhas as $linha) {
                $this->pdf->textBox($this->margem, $y, $this->wPrint, $passo, $linha[0], $fonte, 'T', 'L', false, '', true);
                if ($linha[1] !== '') {
                    $this->pdf->textBox($this->margem, $y, $this->wPrint, $passo, $linha[1], $fonte, 'T', 'R', false, '', true);
                }
                $y += $passo;
            }
        }
        return $y+3;
    }

    /**
     * Calcula a altura do bloco IX
     * Depende do conteudo de infCpl
     *
     * @return float
     */
    protected function calculateHeighBlokIX()
    {
        $papel = [$this->paperwidth, 100];
        $wprint = $this->paperwidth - (2 * $this->margem);
        $orientacao = 'P';
        $pdf = new Pdf($orientacao, 'mm', $papel);
        $fsize = 7;
        $aFont = ['font'=> $this->fontePadrao, 'size' => 7, 'style' => ''];
        if ($this->paperwidth < 70) {
            $fsize = 5;
            $aFont = ['font'=> $this->fontePadrao, 'size' => 5, 'style' => ''];
        }
        $linhas = str_replace(';', "\n", $this->infCpl);
        $hfont = (imagefontheight($fsize)/72)*13;
        $numlinhas = $pdf->getNumLines($linhas, $wprint, $aFont) + 1;
        $altura = (int) ($numlinhas * $hfont) + 2;
        $extra = count($this->linhasTextoExtra($pdf));
        if ($extra > 0) {
            // linha tracejada, respiro e uma faixa por linha do texto extra
            $altura += 3.5 + ($extra * $this->passoTextoExtra());
        }
        return $altura;
    }

    /**
     * Linhas do texto extra (setExtraContent), já na forma em que são impressas.
     * Cada linha do texto vira uma linha do cupom; um TAB separa o que fica à esquerda do que
     * fica alinhado à direita (ex.: "CREDITO A VISTA\tVALOR R$ 10,00"). O que não couber na
     * largura do papel desce para a linha seguinte.
     *
     * @param Pdf $pdf
     * @return array lista de [texto à esquerda, texto à direita]
     */
    protected function linhasTextoExtra(Pdf $pdf)
    {
        $texto = trim(str_replace(';', "\n", (string) $this->textoExtra));
        if ($texto === '') {
            return [];
        }
        $largura = $this->paperwidth - (2 * $this->margem);
        $fonte = $this->fonteTextoExtra();
        $pdf->setFont($fonte['font'], $fonte['style'], $fonte['size']);
        $medir = function ($parte) use ($pdf) {
            return $pdf->getStringWidth(mb_convert_encoding($parte, 'ISO-8859-1', 'UTF-8'));
        };
        $linhas = [];
        foreach (preg_split('/\r\n|\r|\n/', $texto) as $linha) {
            $partes = array_map('trim', explode("\t", $linha, 2));
            $esquerda = $partes[0];
            $direita = isset($partes[1]) ? str_replace("\t", ' ', $partes[1]) : '';
            if ($direita !== '' && $medir($esquerda) + $medir($direita) + 2 <= $largura) {
                $linhas[] = [$esquerda, $direita];
                continue;
            }
            foreach ([$esquerda, $direita] as $parte) {
                if ($parte === '') {
                    continue;
                }
                $pdf->wordWrap($parte, $largura - 1);
                foreach (explode("\n", $parte) as $pedaco) {
                    $linhas[] = [trim($pedaco), ''];
                }
            }
        }
        return $linhas;
    }

    /**
     * @return array fonte do texto extra
     */
    protected function fonteTextoExtra()
    {
        return ['font' => $this->fontePadrao, 'size' => $this->paperwidth < 70 ? 6 : 8, 'style' => ''];
    }

    /**
     * @return float distância entre as linhas do texto extra, em mm
     */
    protected function passoTextoExtra()
    {
        return $this->paperwidth < 70 ? 4.0 : 5.0;
    }
}
