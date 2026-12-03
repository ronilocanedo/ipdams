$ErrorActionPreference='Stop'
$out=Join-Path $PSScriptRoot 'results-finance'
$before=Get-Content -Raw (Join-Path $out 'before-prints.json')|ConvertFrom-Json
$after=Get-Content -Raw (Join-Path $out 'after-prints.json')|ConvertFrom-Json
$checks=@()
foreach($p in $before.PSObject.Properties){
    $actual=$after.($p.Name)
    if($p.Value.sha256 -ne $actual.sha256 -or $p.Value.rows -ne $actual.rows){throw "Print changed table $($p.Name)"}
    $checks+=@{name="Read-only print/export preserves $($p.Name)";status='PASS'}
}
Add-Type -AssemblyName System.IO.Compression.FileSystem
foreach($file in Get-ChildItem $out -File | Where-Object Extension -in '.docx','.xlsx'){
    $zip=[IO.Compression.ZipFile]::OpenRead($file.FullName)
    try{
        $target=if($file.Extension -eq '.docx'){'word/document.xml'}else{'xl/worksheets/sheet1.xml'}
        if(!$zip.GetEntry('[Content_Types].xml') -or !$zip.GetEntry($target)){throw "Invalid OOXML $($file.Name)"}
        foreach($entry in $zip.Entries | Where-Object {$_.FullName.EndsWith('.xml') -or $_.FullName.EndsWith('.rels')}){
            $reader=[IO.StreamReader]::new($entry.Open());try{$xml=$reader.ReadToEnd();$settings=[Xml.XmlReaderSettings]::new();$settings.DtdProcessing='Prohibit';$xr=[Xml.XmlReader]::Create([IO.StringReader]::new($xml),$settings);try{while($xr.Read()) {}}finally{$xr.Dispose()}}finally{$reader.Dispose()}
        }
        $checks+=@{name="Valid OOXML package and XML $($file.Name)";status='PASS'}
    }finally{$zip.Dispose()}
}
@{scope='Every synthetic database table unchanged by reporting; all exported OOXML parts parsed with DTD prohibited';results=$checks}|ConvertTo-Json -Depth 8|Set-Content (Join-Path $out 'artifact-verification.json') -Encoding utf8
Write-Output "PASS $($checks.Count) artifact and read-only integrity checks"
