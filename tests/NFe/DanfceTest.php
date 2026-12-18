<?php

namespace NFePHP\DA\Tests\NFe;

use NFePHP\DA\Legacy\Pdf;
use NFePHP\DA\NFe\Danfce;
use PHPUnit\Framework\TestCase;
use Smalot\PdfParser\Parser;

/**
 * Bloco "TRIBUTOS MERAMENTE INFORMATIVOS" da NFC-e (manual do DANFE NFC-e versão 6.1, item 3.1.3)
 * e texto extra depois do fim do cupom (item 3.1.9).
 */
class DanfceTest extends TestCase
{
    public function testSemGruposDaReformaNaoImprimeOBloco()
    {
        $danfe = $this->danfe($this->semReforma());

        $this->assertSame([], $danfe->tributos());
        $this->assertSame(0.0, $danfe->alturaTributos());
        $this->assertStringNotContainsString('MERAMENTE INFORMATIVOS', $this->texto($danfe->render()));
    }

    public function testTotaisDeCbsIbsEIsVemDoXml()
    {
        $danfe = $this->danfe($this->xml());

        $this->assertSame([
            ['CBS', '18,45'],
            ['IBS UF', '1,03'],
            ['IBS Mun', '1,02'],
            ['IS', '2,00'],
        ], $danfe->tributos());
    }

    public function testBlocoVaiDepoisDasFormasDePagamentoEAntesDaConsulta()
    {
        $texto = $this->texto($this->danfe($this->xml())->render());

        $pagamento = strpos($texto, 'FORMA PAGAMENTO');
        $bloco = strpos($texto, 'TRIBUTOS MERAMENTE INFORMATIVOS');
        $consulta = strpos($texto, 'Consulte pela Chave de Acesso');
        $this->assertNotFalse($bloco);
        $this->assertGreaterThan($pagamento, $bloco);
        $this->assertGreaterThan($bloco, $consulta);
        $this->assertStringContainsString('CBS R$ 18,45', $texto);
        $this->assertStringContainsString('IBS UF R$ 1,03', $texto);
        $this->assertStringContainsString('IBS Mun R$ 1,02', $texto);
        $this->assertStringContainsString('IS R$ 2,00', $texto);
        $this->assertStringContainsString('Valores exibidos apenas para', $texto);
        // a carga tributária aproximada (Lei 12.741) continua, sem se misturar ao bloco
        $this->assertStringContainsString('Lei Federal 12.741/2012): R$ 200,00', $texto);
    }

    public function testPapelCresceExatamenteAAlturaDoBloco()
    {
        $com = $this->danfe($this->xml());
        $com->setExibirTributosItem(false);
        $sem = $this->danfe($this->semReforma());

        $this->assertGreaterThan(8, $com->alturaTributos());
        $this->assertEqualsWithDelta(
            $this->alturaPaginaMm($sem->render()) + $com->alturaTributos(),
            $this->alturaPaginaMm($com->render()),
            0.05
        );
    }

    public function testTotalDeIcmsEntraNoBlocoQuandoTemValor()
    {
        // o XML de exemplo tem ICMS zerado: o bloco não fala de ICMS
        $this->assertNotContains('ICMS', array_column($this->danfe($this->xml())->tributos(), 0));

        $comIcms = function (string $xml): string {
            return preg_replace('#(<ICMSTot><vBC>)[\d.]+(</vBC><vICMS>)[\d.]+(</vICMS>)#', '${1}1000.00${2}170.00${3}', $xml, 1);
        };
        $danfe = $this->danfe($comIcms($this->xml()));
        $this->assertSame(
            [['ICMS', '170,00'], ['CBS', '18,45'], ['IBS UF', '1,03'], ['IBS Mun', '1,02'], ['IS', '2,00']],
            $danfe->tributos()
        );
        foreach ([58, 80] as $largura) {
            $danfe = $this->danfe($comIcms($this->xml()));
            $danfe->setPaperWidth($largura);
            $danfe->setFont('arial');
            $linhas = $danfe->linhas();
            $this->assertStringContainsString('ICMS R$ 170,00', implode(' ', $linhas));
            foreach ($linhas as $linha) {
                $this->assertLessThanOrEqual($largura - 4, $danfe->larguraTexto($linha), "papel de {$largura} mm");
            }
        }
        $this->assertStringContainsString('ICMS R$ 170,00', $this->texto($this->danfe($comIcms($this->xml()))->render()));

        // nota antiga, sem os grupos da reforma, com ICMS: o bloco sai só com o ICMS
        $antiga = $this->danfe($comIcms($this->semReforma()));
        $this->assertSame([['ICMS', '170,00']], $antiga->tributos());
        $this->assertStringContainsString('TRIBUTOS MERAMENTE INFORMATIVOS', $this->texto($antiga->render()));
    }

    public function testTributoZeradoOuMonofasicoSemValorNaoAparece()
    {
        $xml = str_replace('<ISTot><vIS>2.00</vIS></ISTot>', '<ISTot><vIS>0.00</vIS></ISTot>', $this->xml());

        $this->assertSame([['CBS', '18,45'], ['IBS UF', '1,03'], ['IBS Mun', '1,02']], $this->danfe($xml)->tributos());
    }

    public function testMonofasicoComValorAparece()
    {
        $xml = str_replace(
            ['<vIBSMono>0.00</vIBSMono>', '<vCBSMono>0.00</vCBSMono>'],
            ['<vIBSMono>0.62</vIBSMono>', '<vCBSMono>5.58</vCBSMono>'],
            $this->xml()
        );
        $rotulos = array_column($this->danfe($xml)->tributos(), 1, 0);

        $this->assertSame('5,58', $rotulos['CBS Monof.']);
        $this->assertSame('0,62', $rotulos['IBS Monof.']);
        $this->assertArrayNotHasKey('CBS Monof. Reten.', $rotulos);
    }

    public function testSemDivisaoPorEnteMostraOIbsTotal()
    {
        $xml = preg_replace('#<gIBSUF><vDif>.*?</gIBSMun>(<vIBS>2\.05</vIBS>)#', '$1', $this->xml());

        $this->assertSame([['CBS', '18,45'], ['IBS', '2,05'], ['IS', '2,00']], $this->danfe($xml)->tributos());
    }

    /**
     * Um tributo nunca é partido entre duas linhas e nenhuma linha passa da largura do bloco,
     * do papel de 58 mm ao de 80 mm.
     */
    public function testLinhasCabemEmQualquerLargura()
    {
        foreach ([58, 72, 80] as $largura) {
            $danfe = $this->danfe($this->xml());
            $danfe->setPaperWidth($largura);
            $danfe->setFont('arial');
            $linhas = $danfe->linhas();

            $this->assertSame(4, substr_count(implode('  |  ', $linhas), 'R$'), "papel de {$largura} mm");
            foreach ($linhas as $linha) {
                $this->assertMatchesRegularExpression('/^[A-Za-z. ]+ R\$ [\d.,]+(  \|  [A-Za-z. ]+ R\$ [\d.,]+)*$/', $linha);
                $this->assertLessThanOrEqual($largura - 6, $danfe->larguraTexto($linha), "papel de {$largura} mm");
            }
            $this->assertStringStartsWith('%PDF', $danfe->render());
        }
        // 80 mm: os quatro tributos repartidos em duas linhas iguais, não 3 + 1
        $danfe = $this->danfe($this->xml());
        $danfe->setFont('arial');
        $this->assertSame(
            ['CBS R$ 18,45  |  IBS UF R$ 1,03', 'IBS Mun R$ 1,02  |  IS R$ 2,00'],
            $danfe->linhas()
        );
    }

    public function testItemTrazCbsIbsEIsDoXml()
    {
        $danfe = $this->danfe($this->xml());

        $this->assertSame([['CBS', '9,00'], ['IBS', '1,00'], ['IS', '1,00']], $danfe->tributosItem(0));
        $this->assertSame([['CBS', '9,45'], ['IBS', '1,05'], ['IS', '1,00']], $danfe->tributosItem(1));
        $this->assertSame(
            ["Meramente informativo\u{00A0}\u{00A0}\u{00A0}CBS R$ 9,00\u{00A0}\u{00A0}\u{00A0}IBS R$ 1,00\u{00A0}\u{00A0}\u{00A0}IS R$ 1,00"],
            $danfe->linhasItem(0)
        );
    }

    public function testItemSemValorDeCbsIbsEIsNaoGanhaLinha()
    {
        // sem os grupos no item
        $this->assertSame([], $this->danfe($this->semReforma())->linhasItem(0));
        // com os grupos zerados (redução de 100%, por exemplo) e sem IS
        $xml = preg_replace('#<IS><CSTIS>.*?</IS>#', '', $this->xml());
        $xml = preg_replace('#<v(IBSUF|IBSMun|IBS|CBS)>[\d.]+</v\1>(?=.*</det>)#', '<v$1>0.00</v$1>', $xml);
        $danfe = $this->danfe($xml);
        $this->assertSame([], $danfe->tributosItem(0));
        $this->assertStringNotContainsString('Meramente informativo', $this->texto($danfe->render()));
    }

    public function testItemMostraOIcmsProprioQuandoTemValor()
    {
        // o XML de exemplo é do Simples Nacional, sem ICMS destacado: a linha não fala de ICMS
        $this->assertStringNotContainsString('ICMS', implode(' ', $this->danfe($this->xml())->linhasItem(0)));

        $icms = '<ICMS><ICMS00><orig>0</orig><CST>00</CST><modBC>3</modBC><vBC>1000.00</vBC>'
            . '<pICMS>17.00</pICMS><vICMS>170.00</vICMS></ICMS00></ICMS>';
        $xml = preg_replace('#<ICMS><ICMSSN102>.*?</ICMS>#', $icms, $this->xml(), 1);
        $danfe = $this->danfe($xml);

        $this->assertSame([['ICMS', '170,00'], ['CBS', '9,00'], ['IBS', '1,00'], ['IS', '1,00']], $danfe->tributosItem(0));
        $this->assertSame([['CBS', '9,45'], ['IBS', '1,05'], ['IS', '1,00']], $danfe->tributosItem(1));
        foreach ([58, 80] as $largura) {
            $danfe = $this->danfe($xml);
            $danfe->setPaperWidth($largura);
            $danfe->setFont('arial');
            $linhas = $danfe->linhasItem(0);
            $this->assertStringContainsString('ICMS R$ 170,00', implode(' ', $linhas));
            foreach ($linhas as $linha) {
                $this->assertLessThanOrEqual(($largura - 4) * 0.88, $danfe->larguraTextoItem($linha), "papel de {$largura} mm");
            }
            $this->assertStringStartsWith('%PDF', $danfe->render());
        }
        // item antigo, só com ICMS: também ganha a linha
        $soIcms = preg_replace('#<IS><CSTIS>.*?</IS>|<IBSCBS>.*?</IBSCBS>#', '', $xml);
        $this->assertSame([['ICMS', '170,00']], $this->danfe($soIcms)->tributosItem(0));
    }

    public function testItemMonofasicoMostraOsTotaisDoItem()
    {
        $mono = '<IBSCBS><CST>620</CST><cClassTrib>620001</cClassTrib><gIBSCBSMono>'
            . '<vTotIBSMonoItem>0.62</vTotIBSMonoItem><vTotCBSMonoItem>5.58</vTotCBSMonoItem></gIBSCBSMono></IBSCBS>';
        $xml = preg_replace('#<IS><CSTIS>.*?</IBSCBS>#', $mono, $this->xml(), 1);

        $this->assertSame([['CBS Monof.', '5,58'], ['IBS Monof.', '0,62']], $this->danfe($xml)->tributosItem(0));
    }

    public function testLinhaDoItemSaiNoCupomEPodeSerDesligada()
    {
        $com = $this->danfe($this->xml());
        $sem = $this->danfe($this->xml());
        $sem->setExibirTributosItem(false);
        $pdfCom = $com->render();
        $pdfSem = $sem->render();
        $textoCom = preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $this->texto($pdfCom)));

        $this->assertSame(2, substr_count($textoCom, 'Meramente informativo'));
        $this->assertStringContainsString('Meramente informativo CBS R$ 9,00 IBS R$ 1,00 IS R$ 1,00', $textoCom);
        $this->assertGreaterThan(strpos($textoCom, 'CADEIRA EXEMPLO'), strpos($textoCom, 'CBS R$ 9,00'));
        $this->assertLessThan(strpos($textoCom, 'MESA EXEMPLO'), strpos($textoCom, 'CBS R$ 9,00'));
        // desligada: some a linha dos itens, o bloco de totais continua
        $textoSem = $this->texto($pdfSem);
        $this->assertStringNotContainsString('Meramente informativo', $textoSem);
        $this->assertStringContainsString('TRIBUTOS MERAMENTE INFORMATIVOS', $textoSem);
        // cada item cresce uma linha de 6 pt mais o respiro
        $this->assertEqualsWithDelta(
            $this->alturaPaginaMm($pdfSem) + 2 * (6 * 25.4 / 72 + 0.6),
            $this->alturaPaginaMm($pdfCom),
            0.05
        );
    }

    public function testLinhaDoItemCabeNoPapelEstreitoESomeNoResumido()
    {
        foreach ([58, 80] as $largura) {
            $danfe = $this->danfe($this->xml());
            $danfe->setPaperWidth($largura);
            $danfe->setFont('arial');
            $linhas = $danfe->linhasItem(0);
            $this->assertStringContainsString('IS R$ 1,00', implode(' ', $linhas));
            foreach ($linhas as $linha) {
                $this->assertLessThanOrEqual(($largura - 4) * 0.88, $danfe->larguraTextoItem($linha), "papel de {$largura} mm");
            }
            $this->assertStringStartsWith('%PDF', $danfe->render());
        }
        $resumido = $this->danfe($this->xml());
        $resumido->setPrintResume(true);
        $texto = $this->texto($resumido->render());
        $this->assertStringNotContainsString('Meramente informativo', $texto);
        $this->assertStringContainsString('TRIBUTOS MERAMENTE INFORMATIVOS', $texto);
    }

    public function testTextoExtraVaiDepoisDasMensagensDoContribuinte()
    {
        $sem = $this->danfe($this->xml());
        $com = $this->danfe($this->xml());
        $com->setExtraContent("VISA CREDITO\nCREDITO A VISTA\tVALOR R$ 1.050,00\nTERMINAL 123\tAUT 987654");
        $pdf = $com->render();
        $texto = $this->texto($pdf);

        $mensagem = strpos($texto, 'Obrigado pela preferencia');
        $extra = strpos($texto, 'VISA CREDITO');
        $this->assertNotFalse($mensagem);
        $this->assertGreaterThan($mensagem, $extra);
        $this->assertStringContainsString('AUT 987654', $texto);
        // linha tracejada e respiro (3,5 mm) mais três linhas de 5 mm
        $this->assertEqualsWithDelta($this->alturaPaginaMm($sem->render()) + 18.5, $this->alturaPaginaMm($pdf), 0.05);
    }

    public function testTextoExtraSeparaEsquerdaEDireitaPeloTab()
    {
        $danfe = $this->danfe($this->xml());
        $danfe->setExtraContent("VISA CREDITO\nCREDITO A VISTA\tVALOR R$ 1.050,00\nTERMINAL 123\tAUT 987654");
        $this->assertSame(
            [['VISA CREDITO', ''], ['CREDITO A VISTA', 'VALOR R$ 1.050,00'], ['TERMINAL 123', 'AUT 987654']],
            $danfe->linhasExtra()
        );

        // sem espaço para as duas colunas, a da direita desce para a linha de baixo
        $estreito = $this->danfe($this->xml());
        $estreito->setPaperWidth(58);
        $estreito->setExtraContent("BANDEIRA COM NOME BEM COMPRIDO DE CARTAO\tVALOR R$ 1.050,00");
        $linhas = $estreito->linhasExtra();
        $this->assertSame(['VALOR R$ 1.050,00', ''], end($linhas));
        $this->assertGreaterThan(1, count($linhas));
        $this->assertStringStartsWith('%PDF', $estreito->render());

        $vazio = $this->danfe($this->xml());
        $this->assertSame([], $vazio->linhasExtra());
    }

    private function xml(): string
    {
        return file_get_contents(__DIR__ . '/../fixtures/xml/nfce_rtc.xml');
    }

    private function semReforma(): string
    {
        $xml = preg_replace('#<ISTot>.*?</ISTot>|<IBSCBSTot>.*?</IBSCBSTot>#', '', $this->xml());
        return preg_replace('#<IS><CSTIS>.*?</IS>|<IBSCBS>.*?</IBSCBS>#', '', $xml);
    }

    private function danfe(string $xml)
    {
        return new class ($xml) extends Danfce {
            public function tributos(): array
            {
                return $this->tributosInformativos();
            }

            public function alturaTributos(): float
            {
                return $this->calculateHeightTributosInformativos();
            }

            public function linhas(): array
            {
                return $this->linhasTributosInformativos($this->pdfDeMedida(), $this->paperwidth - (2 * $this->margem) - 2);
            }

            public function linhasExtra(): array
            {
                return $this->linhasTextoExtra($this->pdfDeMedida());
            }

            public function tributosItem(int $i): array
            {
                return $this->tributosDoItem($this->det->item($i));
            }

            public function linhasItem(int $i): array
            {
                $largura = ($this->paperwidth - (2 * $this->margem)) * (1 - 0.12);
                return $this->linhasTributosItem($this->pdfDeMedida(), $this->det->item($i), $largura);
            }

            public function larguraTextoItem(string $texto): float
            {
                $fonte = $this->fonteTributosItem();
                $pdf = $this->pdfDeMedida();
                $pdf->setFont($fonte['font'], $fonte['style'], $fonte['size']);
                return $pdf->getStringWidth(mb_convert_encoding($texto, 'ISO-8859-1', 'UTF-8'));
            }

            public function larguraTexto(string $texto): float
            {
                $fonte = $this->fontesTributosInformativos()['valores'];
                $pdf = $this->pdfDeMedida();
                $pdf->setFont($fonte['font'], $fonte['style'], $fonte['size']);
                return $pdf->getStringWidth($texto);
            }

            private function pdfDeMedida(): Pdf
            {
                return new Pdf('P', 'mm', [$this->paperwidth, 100]);
            }
        };
    }

    private function texto(string $pdf): string
    {
        return (new Parser())->parseContent($pdf)->getText();
    }

    private function alturaPaginaMm(string $pdf): float
    {
        $this->assertSame(1, preg_match('#/MediaBox \[0 0 [\d.]+ ([\d.]+)\]#', $pdf, $m));
        return (float) $m[1] * 25.4 / 72;
    }
}
