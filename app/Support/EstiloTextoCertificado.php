<?php

namespace App\Support;

class EstiloTextoCertificado
{
    /** Lê a formatação herdada pelo primeiro trecho de texto, inclusive HTML legado do editor. */
    public static function extrair(string $html, float $tamanho = 18): array
    {
        $estilo = ['color' => 'black', 'font-family' => 'serif', 'font-size' => $tamanho.'px'];
        $doc = new \DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        try {
            $doc->loadHTML('<?xml encoding="utf-8" ?><div>'.$html.'</div>');
            $xpath = new \DOMXPath($doc);
            $texto = $xpath->query('//body//text()[normalize-space(.) != "" and not(ancestor::style) and not(ancestor::script)]')->item(0);
            $ancestrais = [];
            for ($el = $texto?->parentNode; $el instanceof \DOMElement; $el = $el->parentNode) {
                array_unshift($ancestrais, $el);
            }
            foreach ($ancestrais as $el) {
                if (strtolower($el->tagName) === 'font') {
                    if ($el->hasAttribute('color')) $estilo['color'] = $el->getAttribute('color');
                    if ($el->hasAttribute('face')) $estilo['font-family'] = $el->getAttribute('face');
                    $tamanhos = [1 => 10, 2 => 13, 3 => 16, 4 => 18, 5 => 24, 6 => 32, 7 => 48];
                    if (isset($tamanhos[$el->getAttribute('size')])) $estilo['font-size'] = $tamanhos[$el->getAttribute('size')].'px';
                }
                foreach (explode(';', $el->getAttribute('style')) as $declaracao) {
                    $partes = explode(':', $declaracao, 2);
                    if (count($partes) !== 2) continue;
                    $nome = strtolower(trim($partes[0]));
                    $valor = trim(preg_replace('/\s*!important\s*$/i', '', $partes[1]));
                    if (array_key_exists($nome, $estilo) && $valor !== '' && !in_array(strtolower($valor), ['inherit', 'unset'])) {
                        $estilo[$nome] = $valor;
                    }
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
        return $estilo;
    }
}
