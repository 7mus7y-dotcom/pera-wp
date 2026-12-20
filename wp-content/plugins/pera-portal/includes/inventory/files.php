<?php
defined('ABSPATH') || exit;

// Limit both the archive and each expanded XML part. Never follow external relationships.
function pera_inventory_xml($xml)
{
    if (!class_exists('DOMDocument') || !is_string($xml) || !$xml || strlen($xml)>8388608
        || strpos($xml,"\0")!==false || preg_match('/<!DOCTYPE|<!ENTITY/i',$xml)) {
        throw new InvalidArgumentException('Expected UTF-8 XML without external definitions (8 MB maximum).');
    }
    $doc = new DOMDocument();
    if (!@$doc->loadXML($xml,LIBXML_NONET) || $doc->doctype) throw new InvalidArgumentException('Cannot read XML.');
    return $doc;
}

function pera_inventory_xlsx($path)
{
    if (!class_exists('ZipArchive')) throw new InvalidArgumentException('Use CSV or enable PHP ZIP.');
    $zip = new ZipArchive();
    if ($zip->open($path,ZipArchive::RDONLY)!==true) throw new InvalidArgumentException('Invalid XLSX workbook.');
    try {
        $read = static function ($name) use ($zip) {
            $info = $zip->statName($name);
            if (!$info || $info['size']>8388608) throw new InvalidArgumentException('Missing or oversized workbook part. Use a single worksheet.');
            return pera_inventory_xml($zip->getFromName($name,8388609));
        };
        $strings = [];
        if ($zip->locateName('xl/sharedStrings.xml')!==false) {
            foreach ($read('xl/sharedStrings.xml')->getElementsByTagName('si') as $item) $strings[] = $item->textContent;
        }
        $sheet = $read('xl/worksheets/sheet1.xml');
        $rows = [];
        foreach ($sheet->getElementsByTagName('row') as $row) {
            $cells = [];
            foreach ($row->getElementsByTagName('c') as $cell) {
                if (!preg_match('/^([A-Z])[0-9]+$/D',$cell->getAttribute('r'),$m) || $cell->getElementsByTagName('f')->length) {
                    throw new InvalidArgumentException('Use values only in columns A–Z. Paste formulas as values.');
                }
                $type = $cell->getAttribute('t');
                $value = $cell->textContent;
                if ($type==='s') $value = $strings[(int)$value] ?? null;
                if ($value===null || $type==='e') throw new InvalidArgumentException('Invalid spreadsheet cell.');
                $cells[ord($m[1])-65] = $value;
            }
            if ($cells) $rows[] = $cells;
            if (count($rows)>501) throw new InvalidArgumentException('Use at most 500 rows per floor.');
        }
        return $rows;
    } finally { $zip->close(); }
}

function pera_inventory_sheet($file,$columns=null,$required='unit_code')
{
    if (!empty($file['error']) || empty($file['tmp_name']) || filesize($file['tmp_name'])>4194304) {
        throw new InvalidArgumentException('Upload a CSV or XLSX file up to 4 MB.');
    }
    $ext = strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));
    if ($ext==='xlsx') {
        $rows = pera_inventory_xlsx($file['tmp_name']);
    } elseif ($ext==='csv') {
        $handle = new SplFileObject($file['tmp_name']);
        $header = $handle->fgets();
        $sep = substr_count($header,';')>substr_count($header,',') ? ';' : ',';
        $handle->rewind();
        $rows = [];
        while (!$handle->eof()) {
            $row = $handle->fgetcsv($sep,'"','');
            if ($row && $row!==[null]) $rows[] = $row;
            if (count($rows)>501) throw new InvalidArgumentException('Use at most 500 rows per floor.');
        }
    } else throw new InvalidArgumentException('Choose CSV or XLSX.');
    $keys = [];
    foreach (array_shift($rows) ?: [] as $i=>$name) {
        $key = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/','',$name)));
        if (!in_array($key,$columns ?? pera_inventory_columns(),true) || in_array($key,$keys,true)) {
            throw new InvalidArgumentException('Unknown or duplicate header. Download the CSV template for valid columns.');
        }
        $keys[$i]=$key;
    }
    if (!in_array($required,$keys,true)) throw new InvalidArgumentException('Required column missing · '.$required);
    $out = [];
    foreach ($rows as $row) {
        if (trim(implode('',$row))==='') continue;
        if (array_diff_key($row,$keys)) throw new InvalidArgumentException('A row has extra cells.');
        $record = [];
        foreach ($keys as $i=>$key) {
            $value = trim((string)($row[$i] ?? ''));
            if (!preg_match('//u',$value) || strlen($value)>512) throw new InvalidArgumentException('Use UTF-8 and short cell values.');
            $record[$key] = preg_replace("/^'(?=[=+@-])/u",'',$value);
        }
        $out[] = $record;
    }
    return $out;
}

// Rebuild passive drawing elements only. Never serve the submitted SVG verbatim.
function pera_inventory_svg($xml)
{
    $doc = pera_inventory_xml($xml);
    if ($doc->documentElement->localName!=='svg') throw new InvalidArgumentException('Expected an SVG floor drawing.');
    $clean = new DOMDocument();
    $allowed = explode(' ','svg g path polygon polyline rect circle ellipse line text tspan title desc');
    $attrs = explode(' ','id viewBox width height d points x y x1 y1 x2 y2 cx cy r rx ry transform fill fill-rule fill-opacity stroke stroke-width stroke-linecap stroke-linejoin stroke-opacity stroke-dasharray opacity font-size font-weight text-anchor');
    $ids = [];
    $copy = static function ($node,$parent,$depth) use (&$copy,$clean,$allowed,$attrs,&$ids) {
        if ($depth>40) throw new InvalidArgumentException('Drawing is too complex.');
        if (!in_array($node->localName,$allowed,true)) return;
        $target = $clean->createElementNS('http://www.w3.org/2000/svg',$node->localName);
        $parent->appendChild($target);
        foreach ($node->attributes as $attr) {
            $name = $attr->nodeName;
            $value = trim($attr->value);
            if (!in_array($name,$attrs,true)) continue;
            if ($name==='id') {
                if ($value==='' || isset($ids[$value])) throw new InvalidArgumentException('SVG IDs must be unique and nonempty.');
                $ids[$value]=true;
            } elseif (in_array($name,['fill','stroke'],true)) {
                if (!preg_match('/^(?:#[a-f0-9]{3,8}|[a-z]+|rgba?\([0-9.,% ]+\))$/iD',$value)) continue;
            } elseif (preg_match('/[^a-z0-9 %.,+()\-]/i',$value) || stripos($value,'url')!==false) continue;
            $target->setAttribute($name,$value);
        }
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) $copy($child,$target,$depth+1);
            elseif ($child instanceof DOMText) $target->appendChild($clean->createTextNode($child->nodeValue));
        }
    };
    $copy($doc->documentElement,$clean,0);
    if (!$ids || !$clean->documentElement->hasAttribute('viewBox')) throw new InvalidArgumentException('Provide a viewBox and element IDs matching apartment codes.');
    return [$clean->saveXML($clean->documentElement),array_keys($ids)];
}
