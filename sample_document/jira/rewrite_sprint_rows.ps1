# Rewrite task rows 16-63 of a Sprint workbook (Estimate and Actual) from a JSON spec, then recolor the
# Estimate On Time marks and the Actual status marks. Template formulas, charts and styles are kept.
# Spec: { rows: [ {pb, desc, who, hours, est:[14], actual: number|null, act:[14]|null, mark: str|null, markCol: int} ] }
param(
    [Parameter(Mandatory = $true)][string]$Spec,
    [Parameter(Mandatory = $true)][string]$Path
)
$ErrorActionPreference = 'Stop'
$s = Get-Content -Raw -Encoding UTF8 $Spec | ConvertFrom-Json
$COLOR = @{ ontime = 65535; late = 255; early = 5287936; unfinished = 12611584 }
$WHITE = 16777215

function Set-Prop($obj, [string]$name, $v) {
    [void][System.__ComObject].InvokeMember($name, [System.Reflection.BindingFlags]::SetProperty, $null, $obj, @($v))
}
function Set-Cell($ws, [int]$r, [int]$c, $v) { Set-Prop $ws.Cells.Item($r, $c) 'Value2' $v }

$xl = New-Object -ComObject Excel.Application
$xl.Visible = $false
$xl.DisplayAlerts = $false
try {
    $wb = $xl.Workbooks.Open([System.IO.Path]::GetFullPath($Path))
    $est = $wb.Worksheets.Item('Estimate')
    $act = $wb.Worksheets.Item('Actual')
    foreach ($ws in @($est, $act)) {
        $ws.Range('A16:S63').ClearContents() | Out-Null
        Set-Prop $ws.Range('F16:S63').Interior 'Color' $WHITE
    }
    $row = 16
    foreach ($t in $s.rows) {
        foreach ($ws in @($est, $act)) {
            Set-Cell $ws $row 1 ([string]$t.pb)
            Set-Cell $ws $row 2 ([string]$t.desc)
            Set-Cell $ws $row 4 ([string]$t.who)
        }
        Set-Cell $est $row 5 ($t.hours)
        for ($d = 0; $d -lt 14; $d++) { Set-Cell $est $row (6 + $d) ($t.est[$d]) }
        $z = 0; while ([double]$t.est[$z] -ne 0) { $z++ }
        Set-Prop $est.Cells.Item($row, 6 + $z).Interior 'Color' $COLOR['ontime']
        if ($null -ne $t.actual) {
            Set-Cell $act $row 5 ($t.actual)
            for ($d = 0; $d -lt 14; $d++) { Set-Cell $act $row (6 + $d) ($t.act[$d]) }
            Set-Prop $act.Cells.Item($row, 6 + $t.markCol).Interior 'Color' $COLOR[[string]$t.mark]
        }
        $row++
    }
    $wb.Save()
    $wb.Close($true)
    Write-Output "rewritten $Path ($($row - 16) rows)"
}
finally {
    $xl.Quit()
    [System.Runtime.InteropServices.Marshal]::ReleaseComObject($xl) | Out-Null
}
