# Fill a Sprint workbook from a JSON spec, using the Sprint 2 workbook as the template (keeps styles and charts).
# Usage: powershell -ExecutionPolicy Bypass -File fill_sprint_workbook.ps1 -Spec spec.json -Template <xlsx> -Out <xlsx>
param(
    [Parameter(Mandatory = $true)][string]$Spec,
    [Parameter(Mandatory = $true)][string]$Template,
    [Parameter(Mandatory = $true)][string]$Out
)
$ErrorActionPreference = 'Stop'
$s = Get-Content -Raw -Encoding UTF8 $Spec | ConvertFrom-Json
Copy-Item -Force $Template $Out

function Set-Cell($ws, [int]$r, [int]$c, $v) {
    $cell = $ws.Cells.Item($r, $c)
    [void][System.__ComObject].InvokeMember('Value2', [System.Reflection.BindingFlags]::SetProperty, $null, $cell, @($v))
}

$xl = New-Object -ComObject Excel.Application
$xl.Visible = $false
$xl.DisplayAlerts = $false
try {
    $wb = $xl.Workbooks.Open((Resolve-Path $Out).Path)
    $start = [datetime]::ParseExact($s.start, 'yyyy-MM-dd', $null)
    $end = [datetime]::ParseExact($s.end, 'yyyy-MM-dd', $null)
    $memberFormula = '=SUMIF($D$16:$D$63,B{0},$E$16:$E$63)+INT(SUMIF($D$16:$D$63,"All Members",$E$16:$E$63)/4)+IF(ROW()-9>=4-MOD(SUMIF($D$16:$D$63,"All Members",$E$16:$E$63),4),1,0)'

    foreach ($name in @('Estimate', 'Actual')) {
        $ws = $wb.Worksheets.Item($name)
        Set-Cell $ws (2) (3) ($s.module)
        Set-Cell $ws (4) (3) ($start.ToOADate())
        Set-Cell $ws (5) (3) ($end.ToOADate())
        for ($r = 9; $r -le 12; $r++) { $ws.Cells.Item($r, 4).Formula = ($memberFormula -f $r) }
        for ($d = 0; $d -lt 14; $d++) { Set-Cell $ws (15) (6 + $d) ($start.AddDays($d).ToOADate()) }
        $ws.Range('A16:S63').ClearContents() | Out-Null
        $row = 16
        foreach ($t in $s.rows) {
            Set-Cell $ws ($row) (1) ($t.pb)
            Set-Cell $ws ($row) (2) ($t.desc)
            Set-Cell $ws ($row) (4) ($t.who)
            if ($name -eq 'Estimate') {
                Set-Cell $ws ($row) (5) ($t.hours)
                for ($d = 0; $d -lt 14; $d++) { Set-Cell $ws ($row) (6 + $d) ($t.series[$d]) }
            }
            $row++
        }
    }

    $ch = $wb.Worksheets.Item('Chart')
    Set-Cell $ch (1) (1) ($s.module + ': Burndown and Burnup Charts')
    for ($d = 0; $d -lt 14; $d++) {
        $label = "'" + $start.AddDays($d).ToString('dd-MMM', [System.Globalization.CultureInfo]::InvariantCulture)
        Set-Cell $ch (4 + $d) (1) ($label)
        Set-Cell $ch (4 + $d) (6) ($label)
    }
    $titles = @("Sprint $($s.number) Burndown Chart", "Sprint $($s.number) Burnup Chart")
    for ($i = 1; $i -le $ch.ChartObjects().Count; $i++) {
        $c = $ch.ChartObjects($i).Chart
        if ($c.HasTitle) { $c.ChartTitle.Text = $titles[$i - 1] }
    }
    $wb.Worksheets.Item('Estimate').Activate()
    $wb.Save()
    $wb.Close($true)
    Write-Output "written $Out"
}
finally {
    $xl.Quit()
    [System.Runtime.InteropServices.Marshal]::ReleaseComObject($xl) | Out-Null
}
