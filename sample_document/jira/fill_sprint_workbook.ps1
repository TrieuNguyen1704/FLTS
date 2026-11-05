# Fill a Sprint workbook from a JSON spec, using the Sprint 2 workbook as the template (keeps styles and charts),
# then re-mark the "On Time" (yellow) cells of the Estimate sheet.
#
# Fill:     powershell -ExecutionPolicy Bypass -File fill_sprint_workbook.ps1 -Spec spec.json -Template <xlsx> -Out <xlsx>
# Recolor:  powershell -ExecutionPolicy Bypass -File fill_sprint_workbook.ps1 -RecolorOnly -Template <xlsx> -Out <xlsx>
#
# Marking rule (same as the Sprint 1 workbook): in each task row of the Estimate sheet, the yellow cell is the
# first day on which the remaining effort reaches 0, i.e. the planned completion day. All other day cells are white;
# empty rows carry no mark.
param(
    [string]$Spec,
    [Parameter(Mandatory = $true)][string]$Template,
    [Parameter(Mandatory = $true)][string]$Out,
    [switch]$RecolorOnly
)
$ErrorActionPreference = 'Stop'
Copy-Item -Force $Template $Out

$WHITE = 16777215   # RGB(255,255,255)
$YELLOW = 65535     # RGB(255,255,0) in Excel's BGR integer form

function Set-Prop($obj, [string]$name, $v) {
    [void][System.__ComObject].InvokeMember($name, [System.Reflection.BindingFlags]::SetProperty, $null, $obj, @($v))
}
function Set-Cell($ws, [int]$r, [int]$c, $v) { Set-Prop $ws.Cells.Item($r, $c) 'Value2' $v }

function Update-OnTimeMarks($ws) {
    for ($r = 16; $r -le 63; $r++) {
        Set-Prop $ws.Range("F$($r):S$($r)").Interior 'Color' $WHITE
        if (-not $ws.Cells.Item($r, 1).Value2) { continue }
        for ($c = 6; $c -le 19; $c++) {
            $v = $ws.Cells.Item($r, $c).Value2
            if ($null -ne $v -and [double]$v -eq 0) { Set-Prop $ws.Cells.Item($r, $c).Interior 'Color' $YELLOW; break }
        }
    }
}

$xl = New-Object -ComObject Excel.Application
$xl.Visible = $false
$xl.DisplayAlerts = $false
try {
    $wb = $xl.Workbooks.Open((Resolve-Path $Out).Path)
    if (-not $RecolorOnly) {
        $s = Get-Content -Raw -Encoding UTF8 $Spec | ConvertFrom-Json
        $start = [datetime]::ParseExact($s.start, 'yyyy-MM-dd', $null)
        $end = [datetime]::ParseExact($s.end, 'yyyy-MM-dd', $null)
        $memberFormula = '=SUMIF($D$16:$D$63,B{0},$E$16:$E$63)+INT(SUMIF($D$16:$D$63,"All Members",$E$16:$E$63)/4)+IF(ROW()-9>=4-MOD(SUMIF($D$16:$D$63,"All Members",$E$16:$E$63),4),1,0)'

        foreach ($name in @('Estimate', 'Actual')) {
            $ws = $wb.Worksheets.Item($name)
            Set-Cell $ws 2 3 ($s.module)
            Set-Cell $ws 4 3 ($start.ToOADate())
            Set-Cell $ws 5 3 ($end.ToOADate())
            for ($r = 9; $r -le 12; $r++) {
                if ($name -eq 'Estimate') {
                    Set-Prop $ws.Cells.Item($r, 4) 'Formula' ($memberFormula -f $r)
                } else {
                    # Same layout as the Sprint 1 workbook: D = planned (from Estimate), E = actual (blank until data exists)
                    Set-Prop $ws.Cells.Item($r, 4) 'Formula' "=Estimate!D$r"
                    Set-Prop $ws.Cells.Item($r, 5) 'Formula' ('=IF(COUNTA($E$16:$E$63)=0,"",' + ($memberFormula -f $r).Substring(1) + ')')
                }
            }
            for ($d = 0; $d -lt 14; $d++) { Set-Cell $ws 15 (6 + $d) ($start.AddDays($d).ToOADate()) }
            $ws.Range('A16:S63').ClearContents() | Out-Null
            $row = 16
            foreach ($t in $s.rows) {
                Set-Cell $ws $row 1 ($t.pb)
                Set-Cell $ws $row 2 ($t.desc)
                Set-Cell $ws $row 4 ($t.who)
                if ($name -eq 'Estimate') {
                    Set-Cell $ws $row 5 ($t.hours)
                    for ($d = 0; $d -lt 14; $d++) { Set-Cell $ws $row (6 + $d) ($t.series[$d]) }
                }
                $row++
            }
        }

        $ch = $wb.Worksheets.Item('Chart')
        Set-Cell $ch 1 1 ($s.module + ': Burndown and Burnup Charts')
        for ($d = 0; $d -lt 14; $d++) {
            $label = "'" + $start.AddDays($d).ToString('dd-MMM', [System.Globalization.CultureInfo]::InvariantCulture)
            Set-Cell $ch (4 + $d) 1 $label
            Set-Cell $ch (4 + $d) 6 $label
        }
        $titles = @("Sprint $($s.number) Burndown Chart", "Sprint $($s.number) Burnup Chart")
        for ($i = 1; $i -le $ch.ChartObjects().Count; $i++) {
            $c = $ch.ChartObjects($i).Chart
            if ($c.HasTitle) { $c.ChartTitle.Text = $titles[$i - 1] }
        }
    }
    Update-OnTimeMarks $wb.Worksheets.Item('Estimate')
    $wb.Worksheets.Item('Estimate').Activate()
    $wb.Save()
    $wb.Close($true)
    Write-Output "written $Out"
}
finally {
    $xl.Quit()
    [System.Runtime.InteropServices.Marshal]::ReleaseComObject($xl) | Out-Null
}
