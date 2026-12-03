param([Parameter(Mandatory = $true)][string]$Prompt)

$ErrorActionPreference = 'Stop'
$secretValue = $null
$secretPointer = [IntPtr]::Zero
try {
    # Keep prompt/masking on the terminal and the exact UTF-8 value on PHP's private pipe.
    [Console]::Error.Write($Prompt + ': ')
    $secretValue = Read-Host -AsSecureString
    $secretPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secretValue)
    [Console]::OutputEncoding = [Text.UTF8Encoding]::new($false)
    [Console]::Out.Write([Runtime.InteropServices.Marshal]::PtrToStringBSTR($secretPointer))
    exit 0
}
catch {
    [Console]::Error.WriteLine('Secure password input was cancelled or unavailable.')
    exit 1
}
finally {
    if ($secretPointer -ne [IntPtr]::Zero) {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($secretPointer)
    }
    if ($null -ne $secretValue) {
        $secretValue.Dispose()
    }
}
