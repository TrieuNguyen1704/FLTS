# Apply 'Responsible Member' changes to a Sprint workbook copy (Estimate and Actual sheets) and make the
# member summary use the Sprint 1 formulas (Estimate D9:D12 computed from tasks; Actual D = Estimate, E = actual).
param(
    [Parameter(Mandatory = $true)][string]$Moves,     # JSON array: [{row, to}]
    [Parameter(Mandatory = $true)][string]$Template,
    [Parameter(Mandatory = $true)][string]$Out
)
$ErrorActionPreference = 'Stop'
$mv = Get-Content -Raw -Encoding UTF8 $Moves | ConvertFrom-Json
if ((Resolve-Path $Template).Path -ne [System.IO.Path]::GetFullPath($Out)) { Copy-Item -Force $Template $Out }

function Set-Prop($obj, [string]$name, $v) {
    [void][System.__ComObject].InvokeMember($name, [System.Reflection.BindingFlags]::SetProperty, $null, $obj, @($v))
}
$f = 'SUMIF($D$16:$D$63,B{0},$E$16:$E$63)+INT(SUMIF($D$16:$D$63,"All Members",$E$16:$E$63)/4)+IF(ROW()-9>=4-MOD(SUMIF($D$16:$D$63,"All Members",$E$16:$E$63),4),1,0)'

$xl = New-Object -ComObject Excel.Application
$xl.Visible = $false
$xl.DisplayAlerts = $false
try {
    $wb = $xl.Workbooks.Open([System.IO.Path]::GetFullPath($Out))
    foreach ($name in @('Estimate', 'Actual')) {
        $ws = $wb.Worksheets.Item($name)
        foreach ($m in $mv) { Set-Prop $ws.Cells.Item([int]$m.row, 4) 'Value2' ([string]$m.to) }
        for ($r = 9; $r -le 12; $r++) {
            if ($name -eq 'Estimate') {
                Set-Prop $ws.Cells.Item($r, 4) 'Formula' ('=' + ($f -f $r))
            } else {
                Set-Prop $ws.Cells.Item($r, 4) 'Formula' "=Estimate!D$r"
                Set-Prop $ws.Cells.Item($r, 5) 'Formula' ('=IF(COUNTA($E$16:$E$63)=0,"",' + ($f -f $r) + ')')
            }
        }
    }
    $wb.Save()
    $wb.Close($true)
    Write-Output "written $Out"
}
finally {
    $xl.Quit()
    [System.Runtime.InteropServices.Marshal]::ReleaseComObject($xl) | Out-Null
}
